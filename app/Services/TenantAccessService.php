<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Security\TenantContext;
use DomainException;

/**
 * Enforces strict multi-tenant, branch, class-teacher, and guardian-child IDOR protections.
 */
final class TenantAccessService
{
    /** @return array<string, mixed> */
    public static function requireStudent(int $studentId): array
    {
        $orgId = TenantContext::requireOrganizationId();
        $student = DB::fetchOne(
            'SELECT * FROM students WHERE id = :id AND organization_id = :oid LIMIT 1',
            ['id' => $studentId, 'oid' => $orgId]
        );
        if ($student === null) {
            throw new DomainException(t('error.not_found'));
        }

        $role = TenantContext::roleSlug();
        $userId = TenantContext::userId();

        if ($role === 'parent') {
            $link = DB::fetchOne(
                'SELECT sg.id
                 FROM student_guardians sg
                 INNER JOIN guardians g ON g.id = sg.guardian_id
                 WHERE sg.organization_id = :oid AND sg.student_id = :sid AND g.user_id = :uid LIMIT 1',
                ['oid' => $orgId, 'sid' => $studentId, 'uid' => $userId]
            );
            if ($link === null) {
                throw new DomainException(t('error.forbidden'));
            }
        } elseif (in_array($role, ['teacher', 'assistant_teacher'], true)) {
            $assigned = DB::fetchOne(
                'SELECT cs.id
                 FROM class_students cs
                 INNER JOIN class_teachers ct ON ct.class_id = cs.class_id AND ct.organization_id = cs.organization_id
                 WHERE cs.organization_id = :oid AND cs.student_id = :sid AND ct.teacher_user_id = :uid LIMIT 1',
                ['oid' => $orgId, 'sid' => $studentId, 'uid' => $userId]
            );
            if ($assigned === null) {
                throw new DomainException(t('error.forbidden'));
            }
        } elseif ($role === 'branch_manager' && TenantContext::branchId() !== null) {
            if ((int) $student['branch_id'] !== TenantContext::branchId()) {
                throw new DomainException(t('error.forbidden'));
            }
        }

        return $student;
    }

    /** @return array<string, mixed> */
    public static function requireClass(int $classId): array
    {
        $orgId = TenantContext::requireOrganizationId();
        $class = DB::fetchOne(
            'SELECT * FROM classes WHERE id = :id AND organization_id = :oid LIMIT 1',
            ['id' => $classId, 'oid' => $orgId]
        );
        if ($class === null) {
            throw new DomainException(t('error.not_found'));
        }

        $role = TenantContext::roleSlug();
        if (in_array($role, ['teacher', 'assistant_teacher'], true)) {
            $ct = DB::fetchOne(
                'SELECT id FROM class_teachers WHERE organization_id = :oid AND class_id = :cid AND teacher_user_id = :uid',
                ['oid' => $orgId, 'cid' => $classId, 'uid' => TenantContext::userId()]
            );
            if ($ct === null) {
                throw new DomainException(t('error.forbidden'));
            }
        } elseif ($role === 'branch_manager' && TenantContext::branchId() !== null) {
            if ((int) $class['branch_id'] !== TenantContext::branchId()) {
                throw new DomainException(t('error.forbidden'));
            }
        }

        return $class;
    }

    /** @return list<array<string, mixed>> */
    public static function authorizedStudentsForCurrentUser(): array
    {
        $orgId = TenantContext::requireOrganizationId();
        $role = TenantContext::roleSlug();
        $userId = TenantContext::userId();

        if ($role === 'parent') {
            return DB::fetchAll(
                'SELECT DISTINCT s.*
                 FROM students s
                 INNER JOIN student_guardians sg ON sg.student_id = s.id AND sg.organization_id = s.organization_id
                 INNER JOIN guardians g ON g.id = sg.guardian_id
                 WHERE s.organization_id = :oid AND g.user_id = :uid AND s.status != "archived"
                 ORDER BY s.full_name ASC',
                ['oid' => $orgId, 'uid' => $userId]
            );
        }

        if (in_array($role, ['teacher', 'assistant_teacher'], true)) {
            return DB::fetchAll(
                'SELECT DISTINCT s.*
                 FROM students s
                 INNER JOIN class_students cs ON cs.student_id = s.id AND cs.organization_id = s.organization_id
                 INNER JOIN class_teachers ct ON ct.class_id = cs.class_id AND ct.organization_id = cs.organization_id
                 WHERE s.organization_id = :oid AND ct.teacher_user_id = :uid AND s.status != "archived"
                 ORDER BY s.full_name ASC',
                ['oid' => $orgId, 'uid' => $userId]
            );
        }

        if ($role === 'branch_manager' && TenantContext::branchId() !== null) {
            return DB::fetchAll(
                'SELECT * FROM students WHERE organization_id = :oid AND branch_id = :bid AND status != "archived" ORDER BY full_name ASC',
                ['oid' => $orgId, 'bid' => TenantContext::branchId()]
            );
        }

        return DB::fetchAll(
            'SELECT * FROM students WHERE organization_id = :oid AND status != "archived" ORDER BY full_name ASC',
            ['oid' => $orgId]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function authorizedClassesForCurrentUser(): array
    {
        $orgId = TenantContext::requireOrganizationId();
        $role = TenantContext::roleSlug();
        $userId = TenantContext::userId();

        if (in_array($role, ['teacher', 'assistant_teacher'], true)) {
            return DB::fetchAll(
                'SELECT c.*, b.name AS branch_name
                 FROM classes c
                 INNER JOIN branches b ON b.id = c.branch_id
                 INNER JOIN class_teachers ct ON ct.class_id = c.id AND ct.organization_id = c.organization_id
                 WHERE c.organization_id = :oid AND ct.teacher_user_id = :uid AND c.status = "active"
                 ORDER BY c.name ASC',
                ['oid' => $orgId, 'uid' => $userId]
            );
        }

        if ($role === 'branch_manager' && TenantContext::branchId() !== null) {
            return DB::fetchAll(
                'SELECT c.*, b.name AS branch_name
                 FROM classes c
                 INNER JOIN branches b ON b.id = c.branch_id
                 WHERE c.organization_id = :oid AND c.branch_id = :bid AND c.status = "active"
                 ORDER BY c.name ASC',
                ['oid' => $orgId, 'bid' => TenantContext::branchId()]
            );
        }

        return DB::fetchAll(
            'SELECT c.*, b.name AS branch_name
             FROM classes c
             INNER JOIN branches b ON b.id = c.branch_id
             WHERE c.organization_id = :oid AND c.status = "active"
             ORDER BY c.name ASC',
            ['oid' => $orgId]
        );
    }
}
