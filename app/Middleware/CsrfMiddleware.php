<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Security\AuditLogger;
use App\Security\Csrf;
use App\Security\TenantContext;

final class CsrfMiddleware
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __invoke(Request $request, callable $next): Response
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return $next($request);
        }

        $submitted = $request->header('x-csrf-token') ?? (string) $request->input('_csrf_token', '');
        if (!Csrf::verify($submitted)) {
            AuditLogger::log(
                'security.csrf_failed',
                TenantContext::isAuthenticated() ? TenantContext::organizationId() : null,
                TenantContext::isAuthenticated() ? TenantContext::userId() : null,
                'http',
                null,
                ['path' => $request->path(), 'method' => $request->method()]
            );

            if ($request->wantsJson()) {
                return Response::json(['error' => t('error.csrf_invalid')], 403);
            }
            View::flash('danger', t('error.csrf_invalid'));
            return Response::redirect($request->header('referer') ?: '/login', 302);
        }

        return $next($request);
    }
}
