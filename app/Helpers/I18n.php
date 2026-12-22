<?php

declare(strict_types=1);

namespace App\Helpers;

final class I18n
{
    private static string $locale = 'en';

    /** @var array<string, array<string, string>> */
    private static array $dictionaries = [];

    public static function setLocale(string $locale): void
    {
        $supported = (array) Config::get('app.supported_locales', ['en', 'zh-CN']);
        if (in_array($locale, $supported, true)) {
            self::$locale = $locale;
        }
    }

    public static function getLocale(): string
    {
        return self::$locale;
    }

    public static function isSupported(string $locale): bool
    {
        $supported = (array) Config::get('app.supported_locales', ['en', 'zh-CN']);
        return in_array($locale, $supported, true);
    }

    public static function resolveFromRequest(?string $userLocale = null, ?string $orgLocale = null, ?string $acceptLanguage = null): string
    {
        if (isset($_SESSION['locale']) && self::isSupported((string) $_SESSION['locale'])) {
            return (string) $_SESSION['locale'];
        }
        if ($userLocale !== null && self::isSupported($userLocale)) {
            return $userLocale;
        }
        if ($orgLocale !== null && self::isSupported($orgLocale)) {
            return $orgLocale;
        }
        if ($acceptLanguage !== null && str_contains(strtolower($acceptLanguage), 'zh')) {
            return 'zh-CN';
        }
        return (string) Config::get('app.default_locale', 'en');
    }

    public static function t(string $key, array $replace = [], ?string $locale = null): string
    {
        $loc = $locale && self::isSupported($locale) ? $locale : self::$locale;
        $dict = self::load($loc);
        $fallback = $loc !== 'en' ? self::load('en') : [];

        $text = $dict[$key] ?? $fallback[$key] ?? $key;

        foreach ($replace as $k => $v) {
            $text = str_replace(':' . $k, (string) $v, $text);
        }

        return $text;
    }

    /** @return array<string, string> */
    private static function load(string $locale): array
    {
        if (!isset(self::$dictionaries[$locale])) {
            $file = BASE_PATH . '/resources/lang/' . $locale . '.php';
            self::$dictionaries[$locale] = is_file($file) ? (require $file) : [];
        }
        return self::$dictionaries[$locale];
    }
}
