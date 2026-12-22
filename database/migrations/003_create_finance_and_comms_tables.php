<?php

declare(strict_types=1);

return [
    'up' => static function (PDO $pdo, string $driver): void {
        $pk = $driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fk = $driver === 'sqlite' ? 'INTEGER' : 'BIGINT UNSIGNED';
        $opt = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $pdo->exec("CREATE TABLE IF NOT EXISTS fee_categories (
            id {$pk},
            organization_id {$fk} NOT NULL,
            name_en VARCHAR(120) NOT NULL,
            name_zh VARCHAR(120) NOT NULL,
            billing_cycle VARCHAR(30) NOT NULL DEFAULT 'monthly',
            default_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS student_fees (
            id {$pk},
            organization_id {$fk} NOT NULL,
            student_id {$fk} NOT NULL,
            fee_category_id {$fk} NOT NULL,
            title VARCHAR(150) NOT NULL,
            billing_month VARCHAR(7) NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            due_date DATE NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'unpaid',
            notes VARCHAR(255) NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            FOREIGN KEY (fee_category_id) REFERENCES fee_categories(id) ON DELETE RESTRICT
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_student_fees_org_status ON student_fees (organization_id, status, due_date)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS payments (
            id {$pk},
            organization_id {$fk} NOT NULL,
            student_fee_id {$fk} NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            payment_method VARCHAR(50) NOT NULL,
            reference_no VARCHAR(100) NULL,
            recorded_by {$fk} NOT NULL,
            notes VARCHAR(255) NULL,
            paid_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (student_fee_id) REFERENCES student_fees(id) ON DELETE RESTRICT,
            FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS receipts (
            id {$pk},
            organization_id {$fk} NOT NULL,
            payment_id {$fk} NOT NULL UNIQUE,
            receipt_number VARCHAR(60) NOT NULL UNIQUE,
            file_path VARCHAR(255) NULL,
            issued_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS announcements (
            id {$pk},
            organization_id {$fk} NOT NULL,
            branch_id {$fk} NULL,
            target_class_id {$fk} NULL,
            title_en VARCHAR(180) NOT NULL,
            title_zh VARCHAR(180) NOT NULL,
            body_en TEXT NOT NULL,
            body_zh TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'published',
            created_by {$fk} NOT NULL,
            published_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL,
            FOREIGN KEY (target_class_id) REFERENCES classes(id) ON DELETE SET NULL
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS events (
            id {$pk},
            organization_id {$fk} NOT NULL,
            branch_id {$fk} NULL,
            target_class_id {$fk} NULL,
            title_en VARCHAR(180) NOT NULL,
            title_zh VARCHAR(180) NOT NULL,
            description_en TEXT NULL,
            description_zh TEXT NULL,
            location VARCHAR(190) NULL,
            start_at DATETIME NOT NULL,
            end_at DATETIME NOT NULL,
            created_by {$fk} NOT NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
            id {$pk},
            organization_id {$fk} NULL,
            user_id {$fk} NOT NULL,
            title VARCHAR(180) NOT NULL,
            message TEXT NOT NULL,
            link VARCHAR(255) NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS email_accounts (
            id {$pk},
            organization_id {$fk} NOT NULL,
            user_id {$fk} NOT NULL,
            provider VARCHAR(30) NOT NULL,
            account_email VARCHAR(190) NOT NULL,
            account_identifier VARCHAR(190) NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'connected',
            connected_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE (organization_id, user_id, provider),
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS oauth_tokens (
            id {$pk},
            organization_id {$fk} NOT NULL,
            email_account_id {$fk} NOT NULL UNIQUE,
            access_token_enc TEXT NOT NULL,
            refresh_token_enc TEXT NULL,
            scopes TEXT NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (email_account_id) REFERENCES email_accounts(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS email_templates (
            id {$pk},
            organization_id {$fk} NULL,
            template_key VARCHAR(80) NOT NULL,
            language VARCHAR(16) NOT NULL,
            name VARCHAR(150) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            body_html TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_email_templates_lookup ON email_templates (template_key, language, organization_id)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS email_logs (
            id {$pk},
            organization_id {$fk} NOT NULL,
            sender_user_id {$fk} NOT NULL,
            email_account_id {$fk} NULL,
            sender_email VARCHAR(190) NOT NULL,
            recipient_email VARCHAR(190) NOT NULL,
            guardian_id {$fk} NULL,
            student_id {$fk} NULL,
            template_key VARCHAR(80) NULL,
            language VARCHAR(16) NOT NULL DEFAULT 'en',
            subject VARCHAR(255) NOT NULL,
            provider VARCHAR(30) NOT NULL,
            delivery_status VARCHAR(30) NOT NULL DEFAULT 'queued',
            provider_message_id VARCHAR(190) NULL,
            error_message TEXT NULL,
            sent_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE RESTRICT
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_email_logs_org_status ON email_logs (organization_id, delivery_status)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS email_jobs (
            id {$pk},
            organization_id {$fk} NOT NULL,
            email_log_id {$fk} NOT NULL,
            payload_enc TEXT NOT NULL,
            attempts INT NOT NULL DEFAULT 0,
            max_attempts INT NOT NULL DEFAULT 3,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            next_retry_at DATETIME NOT NULL,
            last_error TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (email_log_id) REFERENCES email_logs(id) ON DELETE CASCADE
        ){$opt}");
    },
    'down' => static function (PDO $pdo): void {
        $tables = [
            'email_jobs', 'email_logs', 'email_templates', 'oauth_tokens', 'email_accounts',
            'notifications', 'events', 'announcements',
            'receipts', 'payments', 'student_fees', 'fee_categories',
        ];
        foreach ($tables as $t) {
            $pdo->exec("DROP TABLE IF EXISTS {$t}");
        }
    },
];
