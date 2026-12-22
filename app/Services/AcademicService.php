<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Security\AuditLogger;
use App\Security\FileStorage;
use DomainException;

final class AcademicService
{
    private const ATTENDANCE_STATUSES = ['present', 'absent', 'late', 'excused'];

    public static function createClass(int $organizationId, int $actorUserId, array $input): int
    {
        $branchId = DB::assertPositiveInt($input['branch_id'] ?? 0, 'branch_id');
        $name = trim((string) ($input['name'] ?? ''));
        $academicYear = trim((string) ($input['academic_year'] ?? gmdate('Y')));
        $capacity = max(1, min(100, (int) ($input['capacity'] ?? 20)));
        $schedule = trim((string) ($input['schedule'] ?? ''));

        if ($name === '') {
            throw new DomainException(t('validation.required'));
        }

        $branch = DB::fetchOne('SELECT id FROM branches WHERE id = :b AND organization_id = :o', [
            'b' => $branchId,
            'o' => $organizationId,
        ]);
        if ($branch === null) {
            throw new DomainException('Invalid branch.');
        }

        $now = utc_now();
        $classId = DB::insert(
            "INSERT INTO classes (organization_id, branch_id, name, academic_year, capacity, schedule, status, created_at, updated_at)
             VALUES (:oid, :bid, :name, :yr, :cap, :sched, 'active', :ca, :ua)",
            [
                'oid' => $organizationId,
                'bid' => $branchId,
                'name' => $name,
                'yr' => $academicYear,
                'cap' => $capacity,
                'sched' => $schedule !== '' ? $schedule : null,
                'ca' => $now,
                'ua' => $now,
            ]
        );

        AuditLogger::log('class.created', $organizationId, $actorUserId, 'class', $classId, ['name' => $name]);
        return $classId;
    }

    public static function assignTeacher(int $organizationId, int $actorUserId, int $classId, int $teacherUserId, bool $isLead = true): void
    {
        $class = DB::fetchOne('SELECT id FROM classes WHERE id = :c AND organization_id = :o', ['c' => $classId, 'o' => $organizationId]);
        $teacher = DB::fetchOne('SELECT id FROM users WHERE id = :u AND organization_id = :o', ['u' => $teacherUserId, 'o' => $organizationId]);
        if ($class === null || $teacher === null) {
            throw new DomainException(t('error.not_found'));
        }

        $exists = DB::fetchOne('SELECT id FROM class_teachers WHERE class_id = :c AND teacher_user_id = :t', [
            'c' => $classId,
            't' => $teacherUserId,
        ]);
        if ($exists === null) {
            DB::insert(
                'INSERT INTO class_teachers (organization_id, class_id, teacher_user_id, is_lead, created_at) VALUES (:o, :c, :t, :lead, :ts)',
                ['o' => $organizationId, 'c' => $classId, 't' => $teacherUserId, 'lead' => $isLead ? 1 : 0, 'ts' => utc_now()]
            );
        }

        AuditLogger::log('class.teacher_assigned', $organizationId, $actorUserId, 'class', $classId, ['teacher_user_id' => $teacherUserId]);
    }

    public static function assignStudent(int $organizationId, int $actorUserId, int $classId, int $studentId): void
    {
        $class = DB::fetchOne('SELECT id, capacity FROM classes WHERE id = :c AND organization_id = :o', ['c' => $classId, 'o' => $organizationId]);
        $student = DB::fetchOne('SELECT id FROM students WHERE id = :s AND organization_id = :o', ['s' => $studentId, 'o' => $organizationId]);
        if ($class === null || $student === null) {
            throw new DomainException(t('error.not_found'));
        }

        $exists = DB::fetchOne('SELECT id FROM class_students WHERE class_id = :c AND student_id = :s', [
            'c' => $classId,
            's' => $studentId,
        ]);
        if ($exists === null) {
            $countRow = DB::fetchOne("SELECT COUNT(*) AS cnt FROM class_students WHERE class_id = :c AND status = 'active'", ['c' => $classId]);
            if ((int) ($countRow['cnt'] ?? 0) >= (int) $class['capacity']) {
                throw new DomainException('Class capacity reached.');
            }
            DB::insert(
                "INSERT INTO class_students (organization_id, class_id, student_id, assigned_at, status) VALUES (:o, :c, :s, :dt, 'active')",
                ['o' => $organizationId, 'c' => $classId, 's' => $studentId, 'dt' => gmdate('Y-m-d')]
            );
        }

        AuditLogger::log('class.student_assigned', $organizationId, $actorUserId, 'class', $classId, ['student_id' => $studentId]);
    }

    /**
     * Records or corrects attendance while preventing duplicate rows per (org, student, date)
     * and recording audit entries for corrections.
     *
     * @param array<int, array{status:string,remarks?:string}> $entries keyed by student_id
     */
    public static function recordClassAttendance(int $organizationId, int $actorUserId, int $classId, string $date, array $entries): void
    {
        TenantAccessService::requireClass($classId);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new DomainException('Invalid attendance date.');
        }

        $now = utc_now();
        $corrections = [];

        DB::transaction(static function () use ($organizationId, $actorUserId, $classId, $date, $entries, $now, &$corrections): void {
            foreach ($entries as $studentId => $entry) {
                $sid = (int) $studentId;
                $status = strtolower(trim((string) ($entry['status'] ?? '')));
                $remarks = trim((string) ($entry['remarks'] ?? ''));

                if (!in_array($status, self::ATTENDANCE_STATUSES, true)) {
                    continue;
                }

                // Verify student is enrolled in this class & org
                $enrolled = DB::fetchOne(
                    'SELECT id FROM class_students WHERE organization_id = :o AND class_id = :c AND student_id = :s',
                    ['o' => $organizationId, 'c' => $classId, 's' => $sid]
                );
                if ($enrolled === null) {
                    continue;
                }

                $existing = DB::fetchOne(
                    'SELECT id, status FROM attendance WHERE organization_id = :o AND student_id = :s AND attendance_date = :dt',
                    ['o' => $organizationId, 's' => $sid, 'dt' => $date]
                );

                if ($existing === null) {
                    DB::insert(
                        'INSERT INTO attendance (organization_id, class_id, student_id, attendance_date, status, remarks, recorded_by, created_at, updated_at)
                         VALUES (:o, :c, :s, :dt, :st, :rem, :rb, :ca, :ua)',
                        [
                            'o' => $organizationId,
                            'c' => $classId,
                            's' => $sid,
                            'dt' => $date,
                            'st' => $status,
                            'rem' => $remarks !== '' ? $remarks : null,
                            'rb' => $actorUserId,
                            'ca' => $now,
                            'ua' => $now,
                        ]
                    );
                } elseif ($existing['status'] !== $status || $remarks !== '') {
                    DB::execute(
                        'UPDATE attendance SET class_id = :c, status = :st, remarks = :rem, updated_by = :ub, updated_at = :ua
                         WHERE id = :id AND organization_id = :o',
                        [
                            'c' => $classId,
                            'st' => $status,
                            'rem' => $remarks !== '' ? $remarks : null,
                            'ub' => $actorUserId,
                            'ua' => $now,
                            'id' => (int) $existing['id'],
                            'o' => $organizationId,
                        ]
                    );
                    if ($existing['status'] !== $status) {
                        $corrections[] = ['student_id' => $sid, 'from' => $existing['status'], 'to' => $status];
                    }
                }
            }
        });

        AuditLogger::log('attendance.recorded', $organizationId, $actorUserId, 'class', $classId, [
            'date' => $date,
            'count' => count($entries),
            'corrections' => $corrections,
        ]);
    }

    public static function saveDailyReport(int $organizationId, int $teacherUserId, array $input, ?array $photoFile = null): int
    {
        $studentId = DB::assertPositiveInt($input['student_id'] ?? 0, 'student_id');
        TenantAccessService::requireStudent($studentId);

        $reportDate = trim((string) ($input['report_date'] ?? gmdate('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $reportDate)) {
            throw new DomainException('Invalid report date.');
        }

        $now = utc_now();
        $existing = DB::fetchOne(
            'SELECT id FROM daily_reports WHERE organization_id = :o AND student_id = :s AND report_date = :dt',
            ['o' => $organizationId, 's' => $studentId, 'dt' => $reportDate]
        );

        $params = [
            'meals' => trim((string) ($input['meals'] ?? '')),
            'food_intake' => trim((string) ($input['food_intake'] ?? '')),
            'nap_minutes' => $input['nap_minutes'] !== '' && $input['nap_minutes'] !== null ? (int) $input['nap_minutes'] : null,
            'mood' => trim((string) ($input['mood'] ?? '')),
            'activities' => trim((string) ($input['activities'] ?? '')),
            'learning_progress' => trim((string) ($input['learning_progress'] ?? '')),
            'observations' => trim((string) ($input['observations'] ?? '')),
            'teacher_remarks' => trim((string) ($input['teacher_remarks'] ?? '')),
        ];

        if ($existing === null) {
            $reportId = DB::insert(
                'INSERT INTO daily_reports (organization_id, student_id, teacher_user_id, report_date, meals, food_intake, nap_minutes, mood, activities, learning_progress, observations, teacher_remarks, created_at, updated_at)
                 VALUES (:o, :s, :t, :dt, :meals, :fi, :nap, :mood, :act, :lp, :obs, :rem, :ca, :ua)',
                [
                    'o' => $organizationId,
                    's' => $studentId,
                    't' => $teacherUserId,
                    'dt' => $reportDate,
                    'meals' => $params['meals'],
                    'fi' => $params['food_intake'],
                    'nap' => $params['nap_minutes'],
                    'mood' => $params['mood'],
                    'act' => $params['activities'],
                    'lp' => $params['learning_progress'],
                    'obs' => $params['observations'],
                    'rem' => $params['teacher_remarks'],
                    'ca' => $now,
                    'ua' => $now,
                ]
            );
        } else {
            $reportId = (int) $existing['id'];
            DB::execute(
                'UPDATE daily_reports SET teacher_user_id = :t, meals = :meals, food_intake = :fi, nap_minutes = :nap, mood = :mood,
                 activities = :act, learning_progress = :lp, observations = :obs, teacher_remarks = :rem, updated_at = :ua
                 WHERE id = :id AND organization_id = :o',
                [
                    't' => $teacherUserId,
                    'meals' => $params['meals'],
                    'fi' => $params['food_intake'],
                    'nap' => $params['nap_minutes'],
                    'mood' => $params['mood'],
                    'act' => $params['activities'],
                    'lp' => $params['learning_progress'],
                    'obs' => $params['observations'],
                    'rem' => $params['teacher_remarks'],
                    'ua' => $now,
                    'id' => $reportId,
                    'o' => $organizationId,
                ]
            );
        }

        if ($photoFile !== null && ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $stored = FileStorage::storeUploadedFile($photoFile, $organizationId, 'daily_reports', false);
            DB::insert(
                'INSERT INTO daily_report_photos (organization_id, daily_report_id, file_path, mime_type, file_size, created_at)
                 VALUES (:o, :rid, :fp, :mime, :sz, :ca)',
                [
                    'o' => $organizationId,
                    'rid' => $reportId,
                    'fp' => $stored['relative_path'],
                    'mime' => $stored['mime_type'],
                    'sz' => $stored['file_size'],
                    'ca' => $now,
                ]
            );
        }

        AuditLogger::log('daily_report.saved', $organizationId, $teacherUserId, 'daily_report', $reportId, [
            'student_id' => $studentId,
            'date' => $reportDate,
        ]);

        return $reportId;
    }
}
