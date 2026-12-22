<?php

declare(strict_types=1);

namespace App\Security;

use App\Helpers\Config;

final class SessionManager
{
    public static function start(): void
    {
        if (PHP_SAPI === 'cli') {
            if (!isset($_SESSION) || !is_array($_SESSION)) {
                $_SESSION = [];
            }
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $savePath = BASE_PATH . '/storage/sessions';
        if (is_dir($savePath) && is_writable($savePath)) {
            session_save_path($savePath);
        }

        $isHttps = self::isHttpsRequest();
        $cookieSecure = (bool) Config::get('security.session.cookie_secure', false) || $isHttps;

        session_name((string) Config::get('security.session.name', 'KINDY_SID'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $cookieSecure,
            'httponly' => true,
            'samesite' => (string) Config::get('security.session.cookie_samesite', 'Lax'),
        ]);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_start();

        self::enforceTimeouts();
    }

    public static function regenerate(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['__created_at'] = $_SESSION['__created_at'] ?? time();
        $_SESSION['__last_activity'] = time();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (PHP_SAPI === 'cli') {
            return;
        }
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function isHttpsRequest(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }
        if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }
        return false;
    }

    private static function enforceTimeouts(): void
    {
        $now = time();
        $idleLimit = ((int) Config::get('security.session.idle_minutes', 30)) * 60;
        $absoluteLimit = ((int) Config::get('security.session.absolute_minutes', 720)) * 60;

        $createdAt = (int) ($_SESSION['__created_at'] ?? 0);
        $lastActivity = (int) ($_SESSION['__last_activity'] ?? 0);

        if ($createdAt === 0) {
            $_SESSION['__created_at'] = $now;
            $_SESSION['__last_activity'] = $now;
            return;
        }

        if (($now - $lastActivity > $idleLimit) || ($now - $createdAt > $absoluteLimit)) {
            $locale = $_SESSION['locale'] ?? null;
            self::destroy();
            session_start();
            $_SESSION['__created_at'] = $now;
            $_SESSION['__last_activity'] = $now;
            if ($locale) {
                $_SESSION['locale'] = $locale;
            }
            return;
        }

        $_SESSION['__last_activity'] = $now;
    }
}
