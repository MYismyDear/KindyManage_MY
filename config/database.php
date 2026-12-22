<?php

declare(strict_types=1);

return [
    'driver' => env('DB_CONNECTION', 'mysql'),
    'host' => env('DB_HOST', 'database'),
    'port' => (int) env('DB_PORT', '3306'),
    'database' => env('DB_DATABASE', 'kindymanage'),
    'username' => env('DB_USERNAME', 'kindy_user'),
    'password' => env('DB_PASSWORD', ''),
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'sqlite_path' => env('DB_SQLITE_PATH', ':memory:'),
];
