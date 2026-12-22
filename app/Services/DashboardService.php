<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Security\AuditLogger;
use App\Security\TenantContext;

final class DashboardService
{
    /** @return array<string, mixed> */
    public static function getMetricsForCurrentUser(): array
    {
        $role = TenantContext::roleSlug();
        if ($role === 'super_admin') {
            return self::superAdminMetrics();
        }

        $orgId = TenantContext::requireOrganizationId();

        return match ($role) {
            'parent' => self::parentMetrics($orgId, TenantContext::userId()),
            'teacher', 'assistant_teacher' => self::teacherMetrics($orgId, TenantContext::userId()),
            'finance' => self::financeMetrics($orgId),
            default => self::adminMetrics($orgId),
        };
    }

    /** @return array<string, mixed> */
    private static function superAdminMetrics(): array
    {
        $orgs = DB::fetchOne('SELECT COUNT(*) AS cnt FROM organizations');
        $activeOrgs = DB::fetchOne("SELECT COUNT(*) AS cnt FROM organizations WHERE status = 'active'");
        $users = DB::fetchOne('SELECT COUNT(*) AS cnt FROM users');
        $students = DB::fetchOne("SELECT COUNT(*) AS cnt FROM students WHERE status != 'archived'");

        return [
            'role' => 'super_admin',
            'cards' => [
                'total_organizations' => (int) ($orgs['cnt'] ?? 0),
                'active_organizations' => (int) ($activeOrgs['cnt'] ?? 0),
                'total_users' => (int) ($users['cnt'] ?? 0),
                'total_students' => (int) ($students['cnt'] ?? 0),
            ],
            'chart' => [
                'labels' => ['Organizations', 'Active Orgs', 'Users', 'Students'],
                'values' => [
                    (int) ($orgs['cnt'] ?? 0),
                    (int) ($activeOrgs['cnt'] ?? 0),
                    (int) ($users['cnt'] ?? 0),
                    (int) ($students['cnt'] ?? 0),
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function adminMetrics(int $orgId): array
    {
        $today = gmdate('Y-m-d');
        $students = (int) (DB::fetchOne("SELECT COUNT(*) AS cnt FROM students WHERE organization_id = :o AND status = 'active'", ['o' => $orgId])['cnt'] ?? 0);
        $teachers = (int) (DB::fetchOne(
            "SELECT COUNT(DISTINCT ur.user_id) AS cnt FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id
             WHERE ur.organization_id = :o AND r.slug IN ('teacher', 'assistant_teacher')",
            ['o' => $orgId]
        )['cnt'] ?? 0);
        $classes = (int) (DB::fetchOne("SELECT COUNT(*) AS cnt FROM classes WHERE organization_id = :o AND status = 'active'", ['o' => $orgId])['cnt'] ?? 0);
        $presentToday = (int) (DB::fetchOne(
            "SELECT COUNT(*) AS cnt FROM attendance WHERE organization_id = :o AND attendance_date = :dt AND status IN ('present', 'late')",
            ['o' => $orgId, 'dt' => $today]
        )['cnt'] ?? 0);
        $outstanding = (float) (DB::fetchOne(
            "SELECT COALESCE(SUM(amount - discount_amount - paid_amount), 0) AS bal FROM student_fees WHERE organization_id = :o AND status IN ('unpaid', 'partial', 'overdue')",
            ['o' => $orgId]
        )['bal'] ?? 0);
        $revenue = (float) (DB::fetchOne(
            'SELECT COALESCE(SUM(amount), 0) AS rev FROM payments WHERE organization_id = :o',
            ['o' => $orgId]
        )['rev'] ?? 0);
        $emailsSent = (int) (DB::fetchOne(
            'SELECT COUNT(*) AS cnt FROM email_logs WHERE organization_id = :o',
            ['o' => $orgId]
        )['cnt'] ?? 0);

        $attBreakdown = DB::fetchAll(
            'SELECT status, COUNT(*) AS cnt FROM attendance WHERE organization_id = :o AND attendance_date = :dt GROUP BY status',
            ['o' => $orgId, 'dt' => $today]
        );
        $map = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        foreach ($attBreakdown as $row) {
            $map[(string) $row['status']] = (int) $row['cnt'];
        }

        return [
            'role' => 'admin',
            'cards' => [
                'students' => $students,
                'teachers' => $teachers,
                'classes' => $classes,
                'present_today' => $presentToday,
                'outstanding_fees' => $outstanding,
                'revenue' => $revenue,
                'emails_sent' => $emailsSent,
            ],
            'chart' => [
                'labels' => [t('attendance.present'), t('attendance.absent'), t('attendance.late'), t('attendance.excused')],
                'values' => [$map['present'], $map['absent'], $map['late'], $map['excused']],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function teacherMetrics(int $orgId, int $userId): array
    {
        $today = gmdate('Y-m-d');
        $classes = TenantAccessService::authorizedClassesForCurrentUser();
        $students = TenantAccessService::authorizedStudentsForCurrentUser();
        $reportsToday = (int) (DB::fetchOne(
            'SELECT COUNT(*) AS cnt FROM daily_reports WHERE organization_id = :o AND teacher_user_id = :u AND report_date = :dt',
            ['o' => $orgId, 'u' => $userId, 'dt' => $today]
        )['cnt'] ?? 0);
        $emails = (int) (DB::fetchOne(
            'SELECT COUNT(*) AS cnt FROM email_logs WHERE organization_id = :o AND sender_user_id = :u',
            ['o' => $orgId, 'u' => $userId]
        )['cnt'] ?? 0);

        return [
            'role' => 'teacher',
            'cards' => [
                'assigned_classes' => count($classes),
                'assigned_students' => count($students),
                'reports_today' => $reportsToday,
                'pending_reports' => max(0, count($students) - $reportsToday),
                'emails_sent' => $emails,
            ],
            'chart' => [
                'labels' => ['Reports Completed', 'Reports Pending'],
                'values' => [$reportsToday, max(0, count($students) - $reportsToday)],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function financeMetrics(int $orgId): array
    {
        $income = (float) (DB::fetchOne('SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE organization_id = :o', ['o' => $orgId])['total'] ?? 0);
        $outstanding = (float) (DB::fetchOne("SELECT COALESCE(SUM(amount - discount_amount - paid_amount), 0) AS bal FROM student_fees WHERE organization_id = :o AND status IN ('unpaid', 'partial', 'overdue')", ['o' => $orgId])['bal'] ?? 0);
        $overdueCount = (int) (DB::fetchOne("SELECT COUNT(*) AS cnt FROM student_fees WHERE organization_id = :o AND status = 'overdue'", ['o' => $orgId])['cnt'] ?? 0);
        $paymentsCount = (int) (DB::fetchOne('SELECT COUNT(*) AS cnt FROM payments WHERE organization_id = :o', ['o' => $orgId])['cnt'] ?? 0);

        return [
            'role' => 'finance',
            'cards' => [
                'total_income' => $income,
                'outstanding_fees' => $outstanding,
                'overdue_accounts' => $overdueCount,
                'payments_count' => $paymentsCount,
            ],
            'chart' => [
                'labels' => ['Collected (MYR)', 'Outstanding (MYR)'],
                'values' => [$income, $outstanding],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function parentMetrics(int $orgId, int $userId): array
    {
        $children = TenantAccessService::authorizedStudentsForCurrentUser();
        $childIds = array_column($children, 'id');
        $feeBalance = 0.0;
        $reportCount = 0;

        if (!empty($childIds)) {
            $ph = implode(',', array_fill(0, count($childIds), '?'));
            $feeRow = DB::fetchOne(
                "SELECT COALESCE(SUM(amount - discount_amount - paid_amount), 0) AS bal
                 FROM student_fees WHERE organization_id = ? AND student_id IN ({$ph}) AND status IN ('unpaid', 'partial', 'overdue')",
                array_merge([$orgId], $childIds)
            );
            $feeBalance = (float) ($feeRow['bal'] ?? 0);

            $repRow = DB::fetchOne(
                "SELECT COUNT(*) AS cnt FROM daily_reports WHERE organization_id = ? AND student_id IN ({$ph})",
                array_merge([$orgId], $childIds)
            );
            $reportCount = (int) ($repRow['cnt'] ?? 0);
        }

        $announcements = (int) (DB::fetchOne("SELECT COUNT(*) AS cnt FROM announcements WHERE organization_id = :o AND status = 'published'", ['o' => $orgId])['cnt'] ?? 0);

        return [
            'role' => 'parent',
            'cards' => [
                'children_count' => count($children),
                'daily_reports' => $reportCount,
                'fee_balance' => $feeBalance,
                'announcements' => $announcements,
            ],
            'chart' => [
                'labels' => ['Children', 'Daily Reports', 'Announcements'],
                'values' => [count($children), $reportCount, $announcements],
            ],
        ];
    }
}
