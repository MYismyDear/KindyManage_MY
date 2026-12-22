<?php

declare(strict_types=1);

namespace App\Helpers;

use RuntimeException;

/**
 * Authenticated symmetric encryption (AES-256-GCM) for OAuth tokens and sensitive medical notes.
 */
final class Crypto
{
    private const CIPHER = 'aes-256-gcm';
    private const VERSION = 'v1';

    public static function encrypt(string $plaintext, ?string $rawKeyOverride = null): string
    {
        if ($plaintext === '') {
            return '';
        }

        $key = self::resolveKey($rawKeyOverride);
        $ivLen = openssl_cipher_iv_length(self::CIPHER);
        if ($ivLen === false || $ivLen <= 0) {
            throw new RuntimeException('Invalid cipher IV length.');
        }

        $iv = random_bytes($ivLen);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            16
        );

        if ($ciphertext === false || $tag === '') {
            throw new RuntimeException('Encryption failed.');
        }

        return self::VERSION . ':' . base64_encode($iv) . ':' . base64_encode($tag) . ':' . base64_encode($ciphertext);
    }

    public static function decrypt(string $payload, ?string $rawKeyOverride = null): string
    {
        if ($payload === '') {
            return '';
        }

        $parts = explode(':', $payload, 4);
        if (count($parts) !== 4 || $parts[0] !== self::VERSION) {
            throw new RuntimeException('Malformed encrypted payload.');
        }

        $iv = base64_decode($parts[1], true);
        $tag = base64_decode($parts[2], true);
        $ciphertext = base64_decode($parts[3], true);

        if ($iv === false || $tag === false || $ciphertext === false) {
            throw new RuntimeException('Corrupted encrypted payload encoding.');
        }

        $key = self::resolveKey($rawKeyOverride);
        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            throw new RuntimeException('Decryption or authentication tag verification failed.');
        }

        return $plaintext;
    }

    private static function resolveKey(?string $rawKeyOverride = null): string
    {
        $configured = $rawKeyOverride ?? (string) Config::get('security.encryption_key', '');
        if ($configured === '') {
            $env = (string) Config::get('app.env', 'production');
            if ($env === 'testing') {
                return hash('sha256', 'kindymanage-testing-ephemeral-key', true);
            }
            throw new RuntimeException('APP_ENCRYPTION_KEY is not configured.');
        }

        if (str_starts_with($configured, 'base64:')) {
            $decoded = base64_decode(substr($configured, 7), true);
            if ($decoded !== false && strlen($decoded) === 32) {
                return $decoded;
            }
        }

        if (strlen($configured) === 64 && ctype_xdigit($configured)) {
            $decoded = hex2bin($configured);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        if (strlen($configured) === 32) {
            return $configured;
        }

        return hash('sha256', $configured, true);
    }
}
