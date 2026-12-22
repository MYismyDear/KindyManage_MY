<?php

declare(strict_types=1);

return [
    'up' => static function (PDO $pdo, string $driver): void {
        $pk = $driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fk = $driver === 'sqlite' ? 'INTEGER' : 'BIGINT UNSIGNED';
        $opt = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $pdo->exec("CREATE TABLE IF NOT EXISTS students (
            id {$pk},
            organization_id {$fk} NOT NULL,
            branch_id {$fk} NOT NULL,
            student_code VARCHAR(40) NOT NULL,
            full_name VARCHAR(150) NOT NULL,
            date_of_birth DATE NOT NULL,
            gender VARCHAR(20) NOT NULL,
            enrollment_date DATE NOT NULL,
            medical_notes_enc TEXT NULL,
            emergency_contact VARCHAR(190) NULL,
            photo_path VARCHAR(255) NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE (organization_id, student_code),
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_students_org_branch ON students (organization_id, branch_id, status)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS guardians (
            id {$pk},
            organization_id {$fk} NOT NULL,
            user_id {$fk} NULL,
            full_name VARCHAR(150) NOT NULL,
            primary_email VARCHAR(190) NOT NULL,
            secondary_email VARCHAR(190) NULL,
            phone VARCHAR(40) NOT NULL,
            preferred_language VARCHAR(16) NOT NULL DEFAULT 'en',
            communication_preferences TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE (organization_id, primary_email),
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_guardians_org_user ON guardians (organization_id, user_id)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS student_guardians (
            id {$pk},
            organization_id {$fk} NOT NULL,
            student_id {$fk} NOT NULL,
            guardian_id {$fk} NOT NULL,
            relationship VARCHAR(60) NOT NULL,
            is_emergency_contact TINYINT(1) NOT NULL DEFAULT 0,
            can_receive_billing TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            UNIQUE (student_id, guardian_id),
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            FOREIGN KEY (guardian_id) REFERENCES guardians(id) ON DELETE CASCADE
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_sg_org_guardian ON student_guardians (organization_id, guardian_id)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS classes (
            id {$pk},
            organization_id {$fk} NOT NULL,
            branch_id {$fk} NOT NULL,
            name VARCHAR(120) NOT NULL,
            academic_year VARCHAR(20) NOT NULL,
            capacity INT NOT NULL DEFAULT 20,
            schedule TEXT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_classes_org ON classes (organization_id, branch_id)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS class_students (
            id {$pk},
            organization_id {$fk} NOT NULL,
            class_id {$fk} NOT NULL,
            student_id {$fk} NOT NULL,
            assigned_at DATE NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            UNIQUE (class_id, student_id),
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS class_teachers (
            id {$pk},
            organization_id {$fk} NOT NULL,
            class_id {$fk} NOT NULL,
            teacher_user_id {$fk} NOT NULL,
            is_lead TINYINT(1) NOT NULL DEFAULT 1,
            availability_notes VARCHAR(255) NULL,
            created_at DATETIME NOT NULL,
            UNIQUE (class_id, teacher_user_id),
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
            FOREIGN KEY (teacher_user_id) REFERENCES users(id) ON DELETE CASCADE
        ){$opt}");

        $pdo->exec("CREATE TABLE IF NOT EXISTS attendance (
            id {$pk},
            organization_id {$fk} NOT NULL,
            class_id {$fk} NOT NULL,
            student_id {$fk} NOT NULL,
            attendance_date DATE NOT NULL,
            status VARCHAR(20) NOT NULL,
            remarks VARCHAR(255) NULL,
            recorded_by {$fk} NOT NULL,
            updated_by {$fk} NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE (organization_id, student_id, attendance_date),
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_attendance_org_date ON attendance (organization_id, attendance_date, class_id)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS daily_reports (
            id {$pk},
            organization_id {$fk} NOT NULL,
            student_id {$fk} NOT NULL,
            teacher_user_id {$fk} NOT NULL,
            report_date DATE NOT NULL,
            meals VARCHAR(255) NULL,
            food_intake VARCHAR(100) NULL,
            nap_minutes INT NULL,
            mood VARCHAR(60) NULL,
            activities TEXT NULL,
            learning_progress TEXT NULL,
            observations TEXT NULL,
            teacher_remarks TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE (organization_id, student_id, report_date),
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            FOREIGN KEY (teacher_user_id) REFERENCES users(id) ON DELETE RESTRICT
        ){$opt}");
        $pdo->exec("CREATE INDEX idx_daily_reports_org_date ON daily_reports (organization_id, report_date)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS daily_report_photos (
            id {$pk},
            organization_id {$fk} NOT NULL,
            daily_report_id {$fk} NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            mime_type VARCHAR(80) NOT NULL,
            file_size INT NOT NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (daily_report_id) REFERENCES daily_reports(id) ON DELETE CASCADE
        ){$opt}");
    },
    'down' => static function (PDO $pdo): void {
        $tables = [
            'daily_report_photos', 'daily_reports', 'attendance',
            'class_teachers', 'class_students', 'classes',
            'student_guardians', 'guardians', 'students',
        ];
        foreach ($tables as $t) {
            $pdo->exec("DROP TABLE IF EXISTS {$t}");
        }
    },
];
