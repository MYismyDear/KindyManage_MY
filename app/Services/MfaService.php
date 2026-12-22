<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Helpers\Crypto;

/**
 * Pure PHP RFC 6238 TOTP Multi-Factor Authentication service.
 */
final class MfaService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $length = 20): string
    {
        $bytes = random_bytes($length);
        $bits = '';
        for ($i = 0; $i < strlen($bytes); $i++) {
            $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
        }
        $secret = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $secret .= self::BASE32_ALPHABET[bindec($chunk)];
        }
        return $secret;
    }

    public static function verifyCode(string $base32Secret, string $code, int $window = 1): bool
    {
        $clean = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $clean)) {
            return false;
        }

        $key = self::base32Decode($base32Secret);
        if ($key === '') {
            return false;
        }

        $timeSlice = (int) floor(time() / 30);
        for ($offset = -$window; $offset <= $window; $offset++) {
            if (hash_equals(self::hotp($key, $timeSlice + $offset), $clean)) {
                return true;
            }
        }
        return false;
    }

    public static function currentCode(string $base32Secret, ?int $timestamp = null): string
    {
        $key = self::base32Decode($base32Secret);
        $timeSlice = (int) floor(($timestamp ?? time()) / 30);
        return self::hotp($key, $timeSlice);
    }

    public static function setupForUser(int $userId): string
    {
        $secret = self::generateSecret();
        $enc = Crypto::encrypt($secret);
        $now = utc_now();

        $existing = DB::fetchOne('SELECT id FROM user_mfa WHERE user_id = :u', ['u' => $userId]);
        if ($existing === null) {
            DB::insert(
                'INSERT INTO user_mfa (user_id, secret_enc, enabled, created_at) VALUES (:u, :s, 0, :ts)',
                ['u' => $userId, 's' => $enc, 'ts' => $now]
            );
        } else {
            DB::execute(
                'UPDATE user_mfa SET secret_enc = :s, enabled = 0, verified_at = NULL WHERE user_id = :u',
                ['s' => $enc, 'u' => $userId]
            );
        }
        return $secret;
    }

    public static function enableForUser(int $userId, string $code): bool
    {
        $row = DB::fetchOne('SELECT * FROM user_mfa WHERE user_id = :u', ['u' => $userId]);
        if ($row === null) {
            return false;
        }
        $secret = Crypto::decrypt((string) $row['secret_enc']);
        if (!self::verifyCode($secret, $code)) {
            return false;
        }
        DB::execute(
            'UPDATE user_mfa SET enabled = 1, verified_at = :ts WHERE user_id = :u',
            ['ts' => utc_now(), 'u' => $userId]
        );
        return true;
    }

    public static function isEnabledForUser(int $userId): bool
    {
        $row = DB::fetchOne('SELECT enabled FROM user_mfa WHERE user_id = :u', ['u' => $userId]);
        return $row !== null && (int) $row['enabled'] === 1;
    }

    public static function verifyUserCode(int $userId, string $code): bool
    {
        $row = DB::fetchOne('SELECT secret_enc, enabled FROM user_mfa WHERE user_id = :u', ['u' => $userId]);
        if ($row === null || (int) $row['enabled'] !== 1) {
            return true;
        }
        $secret = Crypto::decrypt((string) $row['secret_enc']);
        return self::verifyCode($secret, $code);
    }

    public static function disableForUser(int $userId): void
    {
        DB::execute('DELETE FROM user_mfa WHERE user_id = :u', ['u' => $userId]);
    }

    private static function hotp(string $key, int $counter): string
    {
        $binCounter = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $binCounter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );
        return str_pad((string) ($truncated % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private static function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $bits = '';
        for ($i = 0; $i < strlen($secret); $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $secret[$i]);
            if ($pos === false) {
                return '';
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }
}
