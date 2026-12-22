<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\DB;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Security\AuditLogger;
use App\Security\TenantContext;
use App\Services\AcademicService;
use App\Services\GuardianService;
use App\Services\OrganizationService;
use App\Services\StudentService;
use App\Services\TenantAccessService;
use DomainException;

final class AcademicController
{
    public function students(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $students = TenantAccessService::authorizedStudentsForCurrentUser();
        $branches = OrganizationService::listBranches($orgId);
        $classes = TenantAccessService::authorizedClassesForCurrentUser();

        return Response::html(View::render('students/index', [
            'title' => t('students.title'),
            'students' => $students,
            'branches' => $branches,
            'classes' => $classes,
        ]));
    }

    public function createStudent(Request $request): Response
    {
        try {
            StudentService::create(
                TenantContext::requireOrganizationId(),
                TenantContext::userId(),
                $request->all(),
                $request->file('photo')
            );
            View::flash('success', 'Student enrolled successfully.');
        } catch (DomainException|\RuntimeException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/students');
    }

    public function viewStudent(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        try {
            $student = TenantAccessService::requireStudent((int) $request->param('id'));
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
            return Response::redirect('/students');
        }

        $guardians = DB::fetchAll(
            'SELECT g.*, sg.relationship, sg.is_emergency_contact
             FROM guardians g
             INNER JOIN student_guardians sg ON sg.guardian_id = g.id
             WHERE sg.organization_id = :o AND sg.student_id = :s',
            ['o' => $orgId, 's' => (int) $student['id']]
        );
        $attendance = DB::fetchAll(
            'SELECT * FROM attendance WHERE organization_id = :o AND student_id = :s ORDER BY attendance_date DESC LIMIT 30',
            ['o' => $orgId, 's' => (int) $student['id']]
        );
        $reports = DB::fetchAll(
            'SELECT dr.*, u.full_name AS teacher_name FROM daily_reports dr
             INNER JOIN users u ON u.id = dr.teacher_user_id
             WHERE dr.organization_id = :o AND dr.student_id = :s ORDER BY dr.report_date DESC LIMIT 15',
            ['o' => $orgId, 's' => (int) $student['id']]
        );

        return Response::html(View::render('students/show', [
            'title' => (string) $student['full_name'],
            'student' => $student,
            'medicalNotes' => StudentService::decryptMedicalNotes($student['medical_notes_enc'] ?? null),
            'guardians' => $guardians,
            'attendance' => $attendance,
            'reports' => $reports,
        ]));
    }

    public function updateStudent(Request $request): Response
    {
        $id = (int) $request->param('id');
        try {
            StudentService::update($id, TenantContext::requireOrganizationId(), TenantContext::userId(), $request->all(), $request->file('photo'));
            View::flash('success', 'Student record updated.');
        } catch (DomainException|\RuntimeException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/students/' . $id);
    }

    public function guardians(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $guardians = DB::fetchAll(
            'SELECT g.*, u.account_status AS portal_status
             FROM guardians g
             LEFT JOIN users u ON u.id = g.user_id
             WHERE g.organization_id = :o ORDER BY g.full_name ASC',
            ['o' => $orgId]
        );
        $students = TenantAccessService::authorizedStudentsForCurrentUser();

        return Response::html(View::render('guardians/index', [
            'title' => t('guardians.title'),
            'guardians' => $guardians,
            'students' => $students,
        ]));
    }

    public function createGuardian(Request $request): Response
    {
        try {
            GuardianService::createAndLink(TenantContext::requireOrganizationId(), TenantContext::userId(), $request->all());
            View::flash('success', 'Guardian linked to student.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/guardians');
    }

    public function inviteGuardian(Request $request): Response
    {
        try {
            GuardianService::sendPortalInvitation(
                (int) $request->param('id'),
                TenantContext::requireOrganizationId(),
                TenantContext::userId()
            );
            View::flash('success', 'Parent portal invitation sent.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/guardians');
    }

    public function classes(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $classes = TenantAccessService::authorizedClassesForCurrentUser();
        $branches = OrganizationService::listBranches($orgId);
        $teachers = DB::fetchAll(
            "SELECT u.id, u.full_name, u.email FROM users u
             INNER JOIN user_roles ur ON ur.user_id = u.id
             INNER JOIN roles r ON r.id = ur.role_id
             WHERE u.organization_id = :o AND r.slug IN ('teacher', 'assistant_teacher', 'branch_manager') AND u.account_status = 'active'",
            ['o' => $orgId]
        );
        $students = TenantAccessService::authorizedStudentsForCurrentUser();

        return Response::html(View::render('classes/index', [
            'title' => t('classes.title'),
            'classes' => $classes,
            'branches' => $branches,
            'teachers' => $teachers,
            'students' => $students,
        ]));
    }

    public function createClass(Request $request): Response
    {
        try {
            AcademicService::createClass(TenantContext::requireOrganizationId(), TenantContext::userId(), $request->all());
            View::flash('success', 'Class created.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/classes');
    }

    public function assignTeacher(Request $request): Response
    {
        try {
            AcademicService::assignTeacher(
                TenantContext::requireOrganizationId(),
                TenantContext::userId(),
                (int) $request->input('class_id'),
                (int) $request->input('teacher_user_id')
            );
            View::flash('success', 'Teacher assigned to class.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/classes');
    }

    public function assignStudent(Request $request): Response
    {
        try {
            AcademicService::assignStudent(
                TenantContext::requireOrganizationId(),
                TenantContext::userId(),
                (int) $request->input('class_id'),
                (int) $request->input('student_id')
            );
            View::flash('success', 'Student assigned to class.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/classes');
    }

    public function attendance(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $role = TenantContext::roleSlug();
        $date = (string) $request->query('date', gmdate('Y-m-d'));

        if ($role === 'parent') {
            $children = TenantAccessService::authorizedStudentsForCurrentUser();
            $cIds = array_column($children, 'id');
            $records = [];
            if (!empty($cIds)) {
                $ph = implode(',', array_fill(0, count($cIds), '?'));
                $records = DB::fetchAll(
                    "SELECT a.*, s.full_name AS student_name, c.name AS class_name
                     FROM attendance a
                     INNER JOIN students s ON s.id = a.student_id
                     INNER JOIN classes c ON c.id = a.class_id
                     WHERE a.organization_id = ? AND a.student_id IN ({$ph})
                     ORDER BY a.attendance_date DESC LIMIT 60",
                    array_merge([$orgId], $cIds)
                );
            }
            return Response::html(View::render('attendance/parent', [
                'title' => t('attendance.title'),
                'records' => $records,
            ]));
        }

        $classes = TenantAccessService::authorizedClassesForCurrentUser();
        $selectedClassId = (int) $request->query('class_id', $classes[0]['id'] ?? 0);
        $classStudents = [];
        $existingMap = [];

        if ($selectedClassId > 0) {
            try {
                TenantAccessService::requireClass($selectedClassId);
                $classStudents = DB::fetchAll(
                    "SELECT s.id, s.student_code, s.full_name
                     FROM students s
                     INNER JOIN class_students cs ON cs.student_id = s.id AND cs.organization_id = s.organization_id
                     WHERE s.organization_id = :o AND cs.class_id = :c AND s.status = 'active'
                     ORDER BY s.full_name ASC",
                    ['o' => $orgId, 'c' => $selectedClassId]
                );
                $attRows = DB::fetchAll(
                    'SELECT student_id, status, remarks FROM attendance WHERE organization_id = :o AND class_id = :c AND attendance_date = :dt',
                    ['o' => $orgId, 'c' => $selectedClassId, 'dt' => $date]
                );
                foreach ($attRows as $r) {
                    $existingMap[(int) $r['student_id']] = $r;
                }
            } catch (DomainException) {
                $selectedClassId = 0;
            }
        }

        return Response::html(View::render('attendance/index', [
            'title' => t('attendance.title'),
            'classes' => $classes,
            'selectedClassId' => $selectedClassId,
            'date' => $date,
            'classStudents' => $classStudents,
            'existingMap' => $existingMap,
        ]));
    }

    public function saveAttendance(Request $request): Response
    {
        $classId = (int) $request->input('class_id', 0);
        $date = (string) $request->input('attendance_date', gmdate('Y-m-d'));
        $statuses = (array) ($request->input('status', []) ?? []);
        $remarks = (array) ($request->input('remarks', []) ?? []);

        $entries = [];
        foreach ($statuses as $sid => $st) {
            $entries[(int) $sid] = [
                'status' => (string) $st,
                'remarks' => (string) ($remarks[$sid] ?? ''),
            ];
        }

        try {
            AcademicService::recordClassAttendance(TenantContext::requireOrganizationId(), TenantContext::userId(), $classId, $date, $entries);
            View::flash('success', t('attendance.saved'));
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/attendance?class_id=' . $classId . '&date=' . urlencode($date));
    }

    public function dailyReports(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $students = TenantAccessService::authorizedStudentsForCurrentUser();
        $sIds = array_column($students, 'id');
        $reports = [];

        if (!empty($sIds)) {
            $ph = implode(',', array_fill(0, count($sIds), '?'));
            $reports = DB::fetchAll(
                "SELECT dr.*, s.full_name AS student_name, u.full_name AS teacher_name,
                        (SELECT id FROM daily_report_photos p WHERE p.daily_report_id = dr.id LIMIT 1) AS photo_id
                 FROM daily_reports dr
                 INNER JOIN students s ON s.id = dr.student_id
                 INNER JOIN users u ON u.id = dr.teacher_user_id
                 WHERE dr.organization_id = ? AND dr.student_id IN ({$ph})
                 ORDER BY dr.report_date DESC, dr.id DESC LIMIT 40",
                array_merge([$orgId], $sIds)
            );
        }

        return Response::html(View::render('reports/index', [
            'title' => t('reports.title'),
            'students' => $students,
            'reports' => $reports,
        ]));
    }

    public function saveDailyReport(Request $request): Response
    {
        try {
            AcademicService::saveDailyReport(
                TenantContext::requireOrganizationId(),
                TenantContext::userId(),
                $request->all(),
                $request->file('photo')
            );
            View::flash('success', 'Daily student report saved.');
        } catch (DomainException|\RuntimeException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/daily-reports');
    }

    public function announcements(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $announcements = DB::fetchAll(
            'SELECT a.*, b.name AS branch_name FROM announcements a LEFT JOIN branches b ON b.id = a.branch_id
             WHERE a.organization_id = :o ORDER BY a.created_at DESC LIMIT 30',
            ['o' => $orgId]
        );
        $events = DB::fetchAll(
            'SELECT e.*, b.name AS branch_name FROM events e LEFT JOIN branches b ON b.id = e.branch_id
             WHERE e.organization_id = :o ORDER BY e.start_at DESC LIMIT 30',
            ['o' => $orgId]
        );
        $branches = OrganizationService::listBranches($orgId);
        $classes = TenantAccessService::authorizedClassesForCurrentUser();

        return Response::html(View::render('announcements/index', [
            'title' => t('nav.announcements'),
            'announcements' => $announcements,
            'events' => $events,
            'branches' => $branches,
            'classes' => $classes,
        ]));
    }

    public function createAnnouncement(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $titleEn = trim((string) $request->input('title_en', ''));
        $titleZh = trim((string) $request->input('title_zh', $titleEn));
        $bodyEn = trim((string) $request->input('body_en', ''));
        $bodyZh = trim((string) $request->input('body_zh', $bodyEn));

        if ($titleEn === '' || $bodyEn === '') {
            View::flash('danger', t('validation.required'));
            return Response::redirect('/announcements');
        }

        $now = utc_now();
        $id = DB::insert(
            "INSERT INTO announcements (organization_id, branch_id, target_class_id, title_en, title_zh, body_en, body_zh, status, created_by, published_at, created_at, updated_at)
             VALUES (:o, :b, :c, :te, :tz, :be, :bz, 'published', :cb, :pa, :ca, :ua)",
            [
                'o' => $orgId,
                'b' => $request->input('branch_id') ? (int) $request->input('branch_id') : null,
                'c' => $request->input('target_class_id') ? (int) $request->input('target_class_id') : null,
                'te' => $titleEn,
                'tz' => $titleZh,
                'be' => $bodyEn,
                'bz' => $bodyZh,
                'cb' => TenantContext::userId(),
                'pa' => $now,
                'ca' => $now,
                'ua' => $now,
            ]
        );
        AuditLogger::log('announcement.published', $orgId, TenantContext::userId(), 'announcement', $id);
        View::flash('success', 'Announcement published.');
        return Response::redirect('/announcements');
    }

    public function createEvent(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $titleEn = trim((string) $request->input('title_en', ''));
        $titleZh = trim((string) $request->input('title_zh', $titleEn));
        $startAt = str_replace('T', ' ', trim((string) $request->input('start_at', ''))) . ':00';
        $endAt = str_replace('T', ' ', trim((string) $request->input('end_at', ''))) . ':00';

        if ($titleEn === '' || strlen($startAt) < 16) {
            View::flash('danger', t('validation.required'));
            return Response::redirect('/announcements');
        }

        $id = DB::insert(
            'INSERT INTO events (organization_id, branch_id, target_class_id, title_en, title_zh, description_en, description_zh, location, start_at, end_at, created_by, created_at)
             VALUES (:o, :b, :c, :te, :tz, :de, :dz, :loc, :sa, :ea, :cb, :ca)',
            [
                'o' => $orgId,
                'b' => $request->input('branch_id') ? (int) $request->input('branch_id') : null,
                'c' => $request->input('target_class_id') ? (int) $request->input('target_class_id') : null,
                'te' => $titleEn,
                'tz' => $titleZh,
                'de' => trim((string) $request->input('description_en', '')),
                'dz' => trim((string) $request->input('description_zh', '')),
                'loc' => trim((string) $request->input('location', '')),
                'sa' => substr($startAt, 0, 19),
                'ea' => strlen($endAt) >= 16 ? substr($endAt, 0, 19) : substr($startAt, 0, 19),
                'cb' => TenantContext::userId(),
                'ca' => utc_now(),
            ]
        );
        AuditLogger::log('event.created', $orgId, TenantContext::userId(), 'event', $id);
        View::flash('success', 'Event added to school calendar.');
        return Response::redirect('/announcements');
    }
}
