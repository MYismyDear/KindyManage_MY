<?php

declare(strict_types=1);

return [
    'up' => static function (PDO $pdo, string $driver): void {
        $pk = $driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fk = $driver === 'sqlite' ? 'INTEGER' : 'BIGINT UNSIGNED';
        $opt = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $pdo->exec("CREATE TABLE IF NOT EXISTS system_flags (
            flag_key VARCHAR(100) PRIMARY KEY,
            flag_value VARCHAR(255) NOT NULL,
            updated_at DATETIME NOT NULL
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS organizations (
            id {$pk},
            name VARCHAR(180) NOT NULL,
            registration_no VARCHAR(80) NOT NULL UNIQUE,
            email VARCHAR(190) NOT NULL,
            phone VARCHAR(40) NOT NULL,
            address TEXT NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'active',
            timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Kuala_Lumpur',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS organization_settings (
            id {$pk},
            organization_id {$fk} NOT NULL UNIQUE,
            default_language VARCHAR(16) NOT NULL DEFAULT 'en',
            logo_path VARCHAR(255) NULL,
            operating_hours TEXT NULL,
            school_calendar TEXT NULL,
            onboarding_completed TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS branches (
            id {$pk},
            organization_id {$fk} NOT NULL,
            name VARCHAR(150) NOT NULL,
            address TEXT NOT NULL,
            phone VARCHAR(40) NULL,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(30) NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_branches_org ON branches (organization_id)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id {$pk},
            organization_id {$fk} NULL,
            branch_id {$fk} NULL,
            full_name VARCHAR(150) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            phone VARCHAR(40) NULL,
            password_hash VARCHAR(255) NOT NULL,
            account_status VARCHAR(40) NOT NULL DEFAULT 'pending_verification',
            preferred_language VARCHAR(16) NOT NULL DEFAULT 'en',
            session_version INT NOT NULL DEFAULT 1,
            email_verified_at DATETIME NULL,
            last_login_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_users_org_status ON users (organization_id, account_status)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS roles (
            id {$pk},
            slug VARCHAR(60) NOT NULL UNIQUE,
            name VARCHAR(100) NOT NULL,
            is_system TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS permissions (
            id {$pk},
            slug VARCHAR(100) NOT NULL UNIQUE,
            module VARCHAR(60) NOT NULL,
            description VARCHAR(255) NOT NULL
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS role_permissions (
            role_id {$fk} NOT NULL,
            permission_id {$fk} NOT NULL,
            PRIMARY KEY (role_id, permission_id),
            FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
            FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS user_roles (
            id {$pk},
            user_id {$fk} NOT NULL,
            role_id {$fk} NOT NULL,
            organization_id {$fk} NULL,
            branch_id {$fk} NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_user_roles_user ON user_roles (user_id, organization_id)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS invitations (
            id {$pk},
            organization_id {$fk} NOT NULL,
            invited_by {$fk} NOT NULL,
            role_id {$fk} NOT NULL,
            branch_id {$fk} NULL,
            full_name VARCHAR(150) NOT NULL,
            email VARCHAR(190) NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            metadata TEXT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            expires_at DATETIME NOT NULL,
            accepted_at DATETIME NULL,
            revoked_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (invited_by) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE RESTRICT
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_invitations_org_email ON invitations (organization_id, email, status)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS email_verifications (
            id {$pk},
            user_id {$fk} NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
            id {$pk},
            user_id {$fk} NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS auth_throttles (
            id {$pk},
            throttle_key CHAR(64) NOT NULL,
            bucket VARCHAR(50) NOT NULL,
            attempted_at DATETIME NOT NULL
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_throttles_lookup ON auth_throttles (throttle_key, attempted_at)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS user_mfa (
            id {$pk},
            user_id {$fk} NOT NULL UNIQUE,
            secret_enc TEXT NOT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 0,
            verified_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ){$opt}");
    },
    'down' => static function (PDO $pdo): void {
        $tables = [
            'user_mfa', 'auth_throttles', 'password_resets', 'email_verifications',
            'invitations', 'user_roles', 'role_permissions', 'permissions', 'roles',
            'users', 'branches', 'organization_settings', 'organizations', 'system_flags',
        ];
        foreach ($tables as $t) {
            $pdo->exec("DROP TABLE IF EXISTS {$t}");
        }
    },
];
