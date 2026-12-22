<?php

declare(strict_types=1);

use App\Helpers\Config;
use App\Helpers\I18n;
use App\Security\Csrf;

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }
        $value = getenv($key);
        if ($value !== false) {
            return $value;
        }
        return $default;
    }
}

if (!function_exists('config')) {
    function config(string $path, mixed $default = null): mixed
    {
        return Config::get($path, $default);
    }
}

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('t')) {
    function t(string $key, array $replace = [], ?string $locale = null): string
    {
        return I18n::t($key, $replace, $locale);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('csp_nonce')) {
    function csp_nonce(): string
    {
        return $GLOBALS['__csp_nonce'] ?? '';
    }
}

if (!function_exists('format_myr')) {
    function format_myr(float|int|string $amount): string
    {
        return 'RM ' . number_format((float) $amount, 2);
    }
}

if (!function_exists('format_date_my')) {
    function format_date_my(?string $utcDatetime, string $format = 'd/m/Y H:i', ?string $tz = null): string
    {
        if ($utcDatetime === null || trim($utcDatetime) === '') {
            return '-';
        }
        try {
            $timezone = $tz ?: (string) config('app.timezone', 'Asia/Kuala_Lumpur');
            $dt = new DateTimeImmutable($utcDatetime, new DateTimeZone('UTC'));
            return $dt->setTimezone(new DateTimeZone($timezone))->format($format);
        } catch (Throwable) {
            return e($utcDatetime);
        }
    }
}

if (!function_exists('utc_now')) {
    function utc_now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('safe_url')) {
    function safe_url(?string $url, string $fallback = '#'): string
    {
        if ($url === null || trim($url) === '') {
            return $fallback;
        }
        $trimmed = trim($url);
        if (str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//')) {
            return $trimmed;
        }
        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (in_array($scheme, ['http', 'https'], true)) {
            return $trimmed;
        }
        return $fallback;
    }
}

if (!function_exists('safe_json')) {
    function safe_json(mixed $data): string
    {
        return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }
}
