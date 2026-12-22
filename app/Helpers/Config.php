<?php

declare(strict_types=1);

namespace App\Helpers;

final class Config
{
    /** @var array<string, array<string, mixed>> */
    private static array $cache = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $file = array_shift($segments);
        if ($file === null || $file === '') {
            return $default;
        }

        if (!isset(self::$cache[$file])) {
            $path = BASE_PATH . '/config/' . $file . '.php';
            self::$cache[$file] = is_file($path) ? (require $path) : [];
        }

        $value = self::$cache[$file];
        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
