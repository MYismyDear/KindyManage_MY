<?php

declare(strict_types=1);

namespace App\Security;

use App\Helpers\Config;

final class PasswordPolicy
{
    /** @return list<string> Validation error translation keys */
    public static function validate(string $password): array
    {
        $errors = [];
        $min = (int) Config::get('security.password.min_length', 10);

        if (mb_strlen($password) < $min) {
            $errors[] = 'validation.password_min';
        }
        if ((bool) Config::get('security.password.require_uppercase', true) && !preg_match('/[A-Z]/', $password)) {
            $errors[] = 'validation.password_upper';
        }
        if ((bool) Config::get('security.password.require_lowercase', true) && !preg_match('/[a-z]/', $password)) {
            $errors[] = 'validation.password_lower';
        }
        if ((bool) Config::get('security.password.require_digit', true) && !preg_match('/[0-9]/', $password)) {
            $errors[] = 'validation.password_digit';
        }
        if ((bool) Config::get('security.password.require_symbol', true) && !preg_match('/[^a-zA-Z0-9]/', $password)) {
            $errors[] = 'validation.password_symbol';
        }

        $weak = ['password123!', 'admin123456!', 'kindymanage1!', 'qwerty12345!'];
        if (in_array(strtolower($password), $weak, true)) {
            $errors[] = 'validation.password_common';
        }

        return $errors;
    }

    public static function hash(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_hash($password, $algo);
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_needs_rehash($hash, $algo);
    }
}
