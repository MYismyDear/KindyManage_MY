<?php

declare(strict_types=1);

return [
    'encryption_key' => env('APP_ENCRYPTION_KEY', ''),
    'session' => [
        'name' => 'KINDY_SID',
        'idle_minutes' => (int) env('SESSION_LIFETIME_MINUTES', '30'),
        'absolute_minutes' => (int) env('SESSION_ABSOLUTE_MINUTES', '720'),
        'cookie_secure' => filter_var(env('SESSION_COOKIE_SECURE', 'false'), FILTER_VALIDATE_BOOLEAN),
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ],
    'password' => [
        'min_length' => 10,
        'require_uppercase' => true,
        'require_lowercase' => true,
        'require_digit' => true,
        'require_symbol' => true,
    ],
    'rate_limits' => [
        'login' => ['max_attempts' => 5, 'decay_seconds' => 900],
        'password_reset' => ['max_attempts' => 5, 'decay_seconds' => 900],
        'email_send' => ['max_attempts' => 60, 'decay_seconds' => 3600],
        'register' => ['max_attempts' => 5, 'decay_seconds' => 3600],
    ],
    'uploads' => [
        'max_bytes' => 5 * 1024 * 1024, // 5 MB
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        'allowed_mimes' => [
            'image/jpeg',
            'image/png',
            'image/webp',
            'application/pdf',
        ],
    ],
];
