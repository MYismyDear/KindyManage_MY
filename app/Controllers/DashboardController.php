<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\DB;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Security\AuditLogger;
use App\Security\FileStorage;
use App\Security\PasswordPolicy;
use App\Security\TenantContext;
use App\Services\DashboardService;
use App\Services\GuardianService;
use App\Services\MfaService;
use App\Services\OrganizationService;
use App\Services\TenantAccessService;
use DomainException;

final class DashboardController
{
    public function index(Request $request): Response
    {
        $metrics = DashboardService::getMetricsForCurrentUser();
        $orgId = TenantContext::organizationId();
        $announcements = [];
        $events = [];

        if ($orgId !== null) {
            $announcements = DB::fetchAll(
                "SELECT * FROM announcements WHERE organization_id = :o AND status = 'published' ORDER BY published_at DESC LIMIT 5",
                ['o' => $orgId]
            );
            $events = DB::fetchAll(
                'SELECT * FROM events WHERE organization_id = :o AND start_at >= :now ORDER BY start_at ASC LIMIT 5',
                ['o' => $orgId, 'now' => utc_now()]
            );
        }

        return Response::html(View::render('dashboard/index', [
            'title' => t('nav.dashboard'),
            'metrics' => $metrics,
            'announcements' => $announcements,
            'events' => $events,
        ]));
    }

    public function onboarding(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $org = OrganizationService::getDetails($orgId);
        $branches = OrganizationService::listBranches($orgId);
        $classes = TenantAccessService::authorizedClassesForCurrentUser();

        return Response::html(View::render('onboarding/wizard', [
            'title' => t('nav.onboarding'),
            'org' => $org,
            'branches' => $branches,
            'classes' => $classes,
        ]));
    }

    public function completeOnboarding(Request $request): Response
    {
        OrganizationService::completeOnboarding(TenantContext::requireOrganizationId(), TenantContext::userId());
        View::flash('success', 'Onboarding completed! Welcome to KindyManage MY.');
        return Response::redirect('/dashboard');
    }

    public function profile(Request $request): Response
    {
        $user = TenantContext::user();
        $mfaEnabled = MfaService::isEnabledForUser((int) $user['id']);
        $mfaPendingSecret = $_SESSION['mfa_setup_secret'] ?? null;

        return Response::html(View::render('profile/index', [
            'title' => t('nav.profile'),
            'user' => $user,
            'mfaEnabled' => $mfaEnabled,
            'mfaPendingSecret' => $mfaPendingSecret,
        ]));
    }

    public function updateProfile(Request $request): Response
    {
        $userId = TenantContext::userId();
        $name = trim((string) $request->input('full_name', ''));
        $phone = trim((string) $request->input('phone', ''));
        $lang = (string) $request->input('preferred_language', 'en');
        if (!in_array($lang, ['en', 'zh-CN'], true)) {
            $lang = 'en';
        }
        if ($name !== '') {
            DB::execute(
                'UPDATE users SET full_name = :n, phone = :p, preferred_language = :l, updated_at = :ua WHERE id = :id',
                ['n' => $name, 'p' => $phone ?: null, 'l' => $lang, 'ua' => utc_now(), 'id' => $userId]
            );
            $_SESSION['locale'] = $lang;
        }

        $newPw = (string) $request->input('new_password', '');
        if ($newPw !== '') {
            $confirm = (string) $request->input('new_password_confirmation', '');
            if ($newPw !== $confirm) {
                View::flash('danger', t('validation.password_mismatch'));
                return Response::redirect('/profile');
            }
            $errs = PasswordPolicy::validate($newPw);
            if (!empty($errs)) {
                View::flash('danger', t($errs[0]));
                return Response::redirect('/profile');
            }
            DB::execute('UPDATE users SET password_hash = :h, session_version = session_version + 1 WHERE id = :id', [
                'h' => PasswordPolicy::hash($newPw),
                'id' => $userId,
            ]);
            $_SESSION['session_version'] = ((int) ($_SESSION['session_version'] ?? 1)) + 1;
            AuditLogger::log('account.password_changed', TenantContext::organizationId(), $userId, 'user', $userId);
        }

        View::flash('success', 'Profile updated.');
        return Response::redirect('/profile');
    }

    public function setupMfa(Request $request): Response
    {
        $secret = MfaService::setupForUser(TenantContext::userId());
        $_SESSION['mfa_setup_secret'] = $secret;
        return Response::redirect('/profile');
    }

    public function verifyMfa(Request $request): Response
    {
        $code = (string) $request->input('code', '');
        if (MfaService::enableForUser(TenantContext::userId(), $code)) {
            unset($_SESSION['mfa_setup_secret']);
            AuditLogger::log('account.mfa_enabled', TenantContext::organizationId(), TenantContext::userId());
            View::flash('success', 'Two-factor authentication enabled.');
        } else {
            View::flash('danger', t('auth.mfa_invalid'));
        }
        return Response::redirect('/profile');
    }

    public function disableMfa(Request $request): Response
    {
        MfaService::disableForUser(TenantContext::userId());
        unset($_SESSION['mfa_setup_secret']);
        AuditLogger::log('account.mfa_disabled', TenantContext::organizationId(), TenantContext::userId());
        View::flash('info', 'Two-factor authentication disabled.');
        return Response::redirect('/profile');
    }

    public function exportMyData(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $data = GuardianService::exportAuthorizedParentData($orgId, TenantContext::userId());
        return Response::json($data)->withHeader('Content-Disposition', 'attachment; filename="kindymanage-pdpa-export.json"');
    }

    /**
     * Authorized private file download endpoint (blocks cross-tenant & IDOR access).
     */
    public function servePrivateFile(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $type = (string) $request->query('type', '');
        $id = (int) $request->query('id', 0);

        try {
            if ($type === 'student_photo') {
                $student = TenantAccessService::requireStudent($id);
                if (empty($student['photo_path'])) {
                    return Response::html('Not Found', 404);
                }
                $fullPath = FileStorage::resolveSafePath((string) $student['photo_path'], $orgId);
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($fullPath) ?: 'application/octet-stream';
                AuditLogger::log('file.student_photo_viewed', $orgId, TenantContext::userId(), 'student', $id);
                return Response::file($fullPath, $mime, basename($fullPath), true);
            }

            if ($type === 'report_photo') {
                $photo = DB::fetchOne(
                    'SELECT drp.*, dr.student_id FROM daily_report_photos drp
                     INNER JOIN daily_reports dr ON dr.id = drp.daily_report_id
                     WHERE drp.id = :id AND drp.organization_id = :oid LIMIT 1',
                    ['id' => $id, 'oid' => $orgId]
                );
                if ($photo === null) {
                    return Response::html('Not Found', 404);
                }
                TenantAccessService::requireStudent((int) $photo['student_id']);
                $fullPath = FileStorage::resolveSafePath((string) $photo['file_path'], $orgId);
                return Response::file($fullPath, (string) $photo['mime_type'], basename($fullPath), true);
            }

            if ($type === 'org_logo') {
                $org = OrganizationService::getDetails($orgId);
                if (empty($org['logo_path'])) {
                    return Response::html('Not Found', 404);
                }
                $fullPath = FileStorage::resolveSafePath((string) $org['logo_path'], $orgId);
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($fullPath) ?: 'image/png';
                return Response::file($fullPath, $mime, basename($fullPath), true);
            }

            return Response::html('Not Found', 404);
        } catch (DomainException|\RuntimeException) {
            return Response::html('Forbidden', 403);
        }
    }
}
