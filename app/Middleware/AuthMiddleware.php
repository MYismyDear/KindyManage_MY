<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Database\DB;
use App\Helpers\I18n;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Security\SessionManager;
use App\Security\TenantContext;

final class AuthMiddleware
{
    public function __construct(private readonly bool $requireVerified = true)
    {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $userId = $_SESSION['user_id'] ?? null;
        $sessionVersion = $_SESSION['session_version'] ?? null;

        if (!$userId) {
            return $this->unauthenticated($request);
        }

        $user = DB::fetchOne('SELECT * FROM users WHERE id = :id LIMIT 1', ['id' => (int) $userId]);
        if ($user === null || (int) $user['session_version'] !== (int) $sessionVersion) {
            SessionManager::destroy();
            return $this->unauthenticated($request);
        }

        if (in_array($user['account_status'], ['suspended', 'disabled'], true)) {
            SessionManager::destroy();
            if ($request->wantsJson()) {
                return Response::json(['error' => t('auth.account_inactive')], 403);
            }
            View::flash('danger', t('auth.account_inactive'));
            return Response::redirect('/login');
        }

        if ($this->requireVerified && $user['account_status'] === 'pending_verification' && $user['email_verified_at'] === null) {
            if ($request->wantsJson()) {
                return Response::json(['error' => t('auth.verification_required')], 403);
            }
            return Response::redirect('/verify-notice');
        }

        // Resolve organization & role strictly from server-side DB records
        $userRole = DB::fetchOne(
            'SELECT ur.*, r.slug AS role_slug, r.name AS role_name
             FROM user_roles ur
             INNER JOIN roles r ON r.id = ur.role_id
             WHERE ur.user_id = :uid
             ORDER BY ur.id ASC LIMIT 1',
            ['uid' => (int) $user['id']]
        );

        if ($userRole === null) {
            SessionManager::destroy();
            return $this->unauthenticated($request);
        }

        // Check if organization is suspended
        if ($user['organization_id'] !== null) {
            $org = DB::fetchOne('SELECT status FROM organizations WHERE id = :oid', ['oid' => (int) $user['organization_id']]);
            if ($org === null || $org['status'] === 'suspended') {
                SessionManager::destroy();
                if ($request->wantsJson()) {
                    return Response::json(['error' => t('auth.org_suspended')], 403);
                }
                View::flash('danger', t('auth.org_suspended'));
                return Response::redirect('/login');
            }
        }

        $permRows = DB::fetchAll(
            'SELECT p.slug
             FROM role_permissions rp
             INNER JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = :rid',
            ['rid' => (int) $userRole['role_id']]
        );
        $permissions = array_column($permRows, 'slug');

        TenantContext::set($user, $userRole, $permissions);

        $orgLocale = null;
        if ($user['organization_id'] !== null) {
            $settings = DB::fetchOne(
                'SELECT default_language FROM organization_settings WHERE organization_id = :oid',
                ['oid' => (int) $user['organization_id']]
            );
            $orgLocale = $settings['default_language'] ?? null;
        }
        I18n::setLocale(I18n::resolveFromRequest(
            $user['preferred_language'] ?? null,
            $orgLocale,
            $request->header('accept-language')
        ));

        return $next($request);
    }

    private function unauthenticated(Request $request): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['error' => t('auth.unauthenticated')], 401);
        }
        return Response::redirect('/login');
    }
}
