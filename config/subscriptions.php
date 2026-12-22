<?php

declare(strict_types=1);

return [
    'currency' => 'MYR',
    'pricing_disclaimer' => 'Initial market-testing prices for validation, subject to commercial confirmation.',
    'plans' => [
        'starter' => [
            'slug' => 'starter',
            'name_en' => 'Starter',
            'name_zh' => '启航版 (Starter)',
            'monthly_price_myr' => 39.00,
            'annual_price_myr' => 390.00,
            'max_students' => 30,
            'max_branches' => 1,
        ],
        'basic' => [
            'slug' => 'basic',
            'name_en' => 'Basic',
            'name_zh' => '基础版 (Basic)',
            'monthly_price_myr' => 79.00,
            'annual_price_myr' => 790.00,
            'max_students' => 80,
            'max_branches' => 3,
        ],
        'professional' => [
            'slug' => 'professional',
            'name_en' => 'Professional',
            'name_zh' => '专业版 (Professional)',
            'monthly_price_myr' => 149.00,
            'annual_price_myr' => 1490.00,
            'max_students' => 150,
            'max_branches' => 10,
        ],
    ],
];
