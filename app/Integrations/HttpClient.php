<?php

declare(strict_types=1);

namespace App\Integrations;

use RuntimeException;

/**
 * Lightweight cURL HTTP client for OAuth 2.0, Gmail API, Microsoft Graph API, and AI endpoints.
 */
final class HttpClient
{
    /**
     * @param array<string, string> $headers
     * @return array{status:int,body:string,json:array<string,mixed>|null}
     */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 20): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('cURL extension is required for external HTTP integrations.');
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        $formattedHeaders = [];
        foreach ($headers as $k => $v) {
            $formattedHeaders[] = $k . ': ' . $v;
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $formattedHeaders,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('HTTP request error: ' . $err);
        }

        $decoded = json_decode($raw, true);
        return [
            'status' => $status,
            'body' => $raw,
            'json' => is_array($decoded) ? $decoded : null,
        ];
    }
}
