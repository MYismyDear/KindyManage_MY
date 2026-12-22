<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\Config;
use App\Http\Request;
use App\Http\Response;
use App\Security\SessionManager;

final class SecurityHeadersMiddleware
{
    public function __invoke(Request $request, callable $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        $GLOBALS['__csp_nonce'] = $nonce;

        /** @var Response $response */
        $response = $next($request);

        $csp = implode('; ', [
            "default-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'none'",
            "form-action 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'nonce-{$nonce}'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
        ]);

        $response = $response
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
            ->withHeader('Content-Security-Policy', $csp);

        if (Config::get('app.env') === 'production' && SessionManager::isHttpsRequest()) {
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
