<?php

declare(strict_types=1);

return [
    'up' => static function (PDO $pdo, string $driver): void {
        $pk = $driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fk = $driver === 'sqlite' ? 'INTEGER' : 'BIGINT UNSIGNED';
        $opt = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $pdo->exec("CREATE TABLE IF NOT EXISTS subscription_plans (
            id {$pk},
            slug VARCHAR(50) NOT NULL UNIQUE,
            name_en VARCHAR(100) NOT NULL,
            name_zh VARCHAR(100) NOT NULL,
            monthly_price_myr DECIMAL(10,2) NOT NULL,
            annual_price_myr DECIMAL(10,2) NOT NULL,
            max_students INT NOT NULL,
            max_branches INT NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS subscriptions (
            id {$pk},
            organization_id {$fk} NOT NULL,
            plan_id {$fk} NOT NULL,
            billing_cycle VARCHAR(20) NOT NULL DEFAULT 'monthly',
            status VARCHAR(30) NOT NULL DEFAULT 'trialing',
            payment_status VARCHAR(30) NOT NULL DEFAULT 'pending',
            trial_ends_at DATETIME NULL,
            current_period_start DATETIME NOT NULL,
            current_period_end DATETIME NOT NULL,
            cancelled_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (plan_id) REFERENCES subscription_plans(id) ON DELETE RESTRICT
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_subscriptions_org ON subscriptions (organization_id, status)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS audit_logs (
            id {$pk},
            organization_id {$fk} NULL,
            actor_user_id {$fk} NULL,
            action VARCHAR(100) NOT NULL,
            entity_type VARCHAR(80) NULL,
            entity_id {$fk} NULL,
            metadata TEXT NULL,
            ip_address VARCHAR(45) NOT NULL,
            created_at DATETIME NOT NULL
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_audit_org_created ON audit_logs (organization_id, created_at)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS pdpa_consents (
            id {$pk},
            organization_id {$fk} NOT NULL,
            user_id {$fk} NOT NULL,
            policy_version VARCHAR(30) NOT NULL,
            purpose VARCHAR(80) NOT NULL,
            consented_at DATETIME NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ){$opt}");
    },
    'down' => static function (PDO $pdo): void {
        $tables = ['pdpa_consents', 'audit_logs', 'subscriptions', 'subscription_plans'];
        foreach ($tables as $t) {
            $pdo->exec("DROP TABLE IF EXISTS {$t}");
        }
    },
];
