<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'KindyManage MY'),
    'env' => env('APP_ENV', 'production'),
    'debug' => filter_var(env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) env('APP_URL', 'http://localhost:8079'), '/'),
    'timezone' => env('APP_TIMEZONE', 'Asia/Kuala_Lumpur'),
    'default_locale' => env('APP_DEFAULT_LOCALE', 'en'),
    'supported_locales' => ['en', 'zh-CN'],
    'future_locales' => ['ms'],
    'trial_days' => (int) env('TRIAL_DAYS', '14'),
    'storage_path' => BASE_PATH . '/storage',
    'private_uploads_path' => BASE_PATH . '/storage/private_uploads',
    'logs_path' => BASE_PATH . '/storage/logs',
];
