<?php

declare(strict_types=1);

define('PUBLIC_BASE_PATH', dirname(__DIR__));

$autoload = PUBLIC_BASE_PATH . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

// Security Headers & CSP Nonce
$cspNonce = base64_encode(random_bytes(16));
$GLOBALS['__pub_csp_nonce'] = $cspNonce;

if (!headers_sent()) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

    $csp = implode('; ', [
        "default-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "frame-ancestors 'none'",
        "form-action 'self'",
        "script-src 'self' 'nonce-{$cspNonce}'",
        "style-src 'self' 'nonce-{$cspNonce}'",
        "img-src 'self' data:",
        "font-src 'self' data:",
        "connect-src 'self'",
    ]);

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Content-Security-Policy: ' . $csp);

    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// Session for CSRF only (no SaaS user authentication or DB)
if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    $sessPath = PUBLIC_BASE_PATH . '/storage/sessions';
    if (is_dir($sessPath) && is_writable($sessPath)) {
        session_save_path($sessPath);
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

    session_name('KINDY_PUB_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function pub_env(string $key, string $default = ''): string
{
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return (string) $val;
    }
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return (string) $_ENV[$key];
    }
    return $default;
}

function system_login_url(): string
{
    return pub_env('SYSTEM_LOGIN_URL', 'http://localhost:8080/login');
}

function public_site_url(): string
{
    return rtrim(pub_env('PUBLIC_SITE_URL', 'http://localhost:8079'), '/');
}

function e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csp_nonce(): string
{
    return (string) ($GLOBALS['__pub_csp_nonce'] ?? '');
}

function supported_locales(): array
{
    return ['zh-CN', 'en'];
}

function resolve_locale(): string
{
    $supported = supported_locales();
    $default = pub_env('PUBLIC_DEFAULT_LOCALE', 'zh-CN');
    if (!in_array($default, $supported, true)) {
        $default = 'zh-CN';
    }

    if (isset($_GET['lang']) && is_string($_GET['lang']) && in_array($_GET['lang'], $supported, true)) {
        $lang = $_GET['lang'];
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie('kindy_pub_lang', $lang, [
                'expires' => time() + 31536000,
                'path' => '/',
                'httponly' => false,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE['kindy_pub_lang'] = $lang;
        return $lang;
    }

    if (isset($_COOKIE['kindy_pub_lang']) && in_array($_COOKIE['kindy_pub_lang'], $supported, true)) {
        return (string) $_COOKIE['kindy_pub_lang'];
    }

    return $default;
}

$GLOBALS['__pub_locale'] = resolve_locale();

function current_locale(): string
{
    return (string) ($GLOBALS['__pub_locale'] ?? 'zh-CN');
}

function t(string $key): string
{
    static $dicts = [];
    $locale = current_locale();

    if (!isset($dicts[$locale])) {
        $file = PUBLIC_BASE_PATH . '/lang/' . $locale . '.php';
        $dicts[$locale] = is_file($file) ? (require $file) : [];
    }
    if (!isset($dicts['en'])) {
        $enFile = PUBLIC_BASE_PATH . '/lang/en.php';
        $dicts['en'] = is_file($enFile) ? (require $enFile) : [];
    }

    return (string) ($dicts[$locale][$key] ?? $dicts['en'][$key] ?? $key);
}

function csrf_token(): string
{
    if (empty($_SESSION['__pub_csrf']) || !is_string($_SESSION['__pub_csrf'])) {
        $_SESSION['__pub_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['__pub_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $submitted): bool
{
    if ($submitted === null || $submitted === '' || empty($_SESSION['__pub_csrf'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['__pub_csrf'], $submitted);
}
