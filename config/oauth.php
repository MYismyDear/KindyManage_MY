<?php

declare(strict_types=1);

return [
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID', ''),
        'client_secret' => env('GOOGLE_CLIENT_SECRET', ''),
        'redirect_uri' => env('GOOGLE_REDIRECT_URI', 'http://localhost:8079/oauth/google/callback'),
        'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
        'token_url' => 'https://oauth2.googleapis.com/token',
        'revoke_url' => 'https://oauth2.googleapis.com/revoke',
        'userinfo_url' => 'https://www.googleapis.com/oauth2/v3/userinfo',
        'scopes' => [
            'https://www.googleapis.com/auth/gmail.send',
            'https://www.googleapis.com/auth/userinfo.email',
        ],
    ],
    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID', ''),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET', ''),
        'tenant_id' => env('MICROSOFT_TENANT_ID', 'common'),
        'redirect_uri' => env('MICROSOFT_REDIRECT_URI', 'http://localhost:8079/oauth/microsoft/callback'),
        'scopes' => [
            'offline_access',
            'User.Read',
            'Mail.Send',
        ],
    ],
    'mail' => [
        'host' => env('MAIL_HOST', 'localhost'),
        'port' => (int) env('MAIL_PORT', '1025'),
        'username' => env('MAIL_USERNAME', ''),
        'password' => env('MAIL_PASSWORD', ''),
        'encryption' => env('MAIL_ENCRYPTION', 'tls'),
        'from_address' => env('MAIL_FROM_ADDRESS', 'noreply@kindymanage.local'),
        'from_name' => env('MAIL_FROM_NAME', 'KindyManage MY'),
    ],
    'ai' => [
        'enabled' => filter_var(env('AI_ASSISTANT_ENABLED', 'true'), FILTER_VALIDATE_BOOLEAN),
        'endpoint' => env('AI_API_ENDPOINT', ''),
        'api_key' => env('AI_API_KEY', ''),
        'model' => env('AI_MODEL', ''),
    ],
];
