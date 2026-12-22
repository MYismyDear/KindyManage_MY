<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Security\AuditLogger;
use App\Security\TenantContext;

final class RbacMiddleware
{
    /** @param list<string>|string $permissionsOrRoles */
    public function __construct(
        private readonly array|string $requiredPermissions = [],
        private readonly array $allowedRoles = []
    ) {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        if (!TenantContext::isAuthenticated()) {
            return Response::redirect('/login');
        }

        $roleSlug = TenantContext::roleSlug();
        if (!empty($this->allowedRoles) && !in_array($roleSlug, $this->allowedRoles, true)) {
            return $this->forbidden($request);
        }

        $perms = is_string($this->requiredPermissions) ? [$this->requiredPermissions] : $this->requiredPermissions;
        foreach ($perms as $perm) {
            if (!TenantContext::hasPermission($perm)) {
                return $this->forbidden($request);
            }
        }

        return $next($request);
    }

    private function forbidden(Request $request): Response
    {
        AuditLogger::log(
            'security.forbidden_access',
            TenantContext::organizationId(),
            TenantContext::userId(),
            'route',
            null,
            ['path' => $request->path(), 'role' => TenantContext::roleSlug()]
        );

        if ($request->wantsJson()) {
            return Response::json(['error' => t('error.forbidden')], 403);
        }
        return Response::html(View::render('errors/403', ['title' => '403 Forbidden']), 403);
    }
}
