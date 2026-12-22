<?php

declare(strict_types=1);

namespace App\Console;

use App\Database\DB;
use App\Security\AuditLogger;
use App\Security\PasswordPolicy;
use DomainException;

final class SuperAdminCommand
{
    public static function execute(array $options): int
    {
        $flag = DB::fetchOne("SELECT flag_value FROM system_flags WHERE flag_key = 'super_admin_initialized'");
        $existing = DB::fetchOne(
            "SELECT ur.id FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE r.slug = 'super_admin' LIMIT 1"
        );

        if (($flag !== null && $flag['flag_value'] === '1') || $existing !== null) {
            fwrite(STDERR, "[ERROR] Initial Platform Super Admin has already been created. Setup is disabled.\n");
            return 1;
        }

        $name = trim((string) ($options['name'] ?? ''));
        $email = strtolower(trim((string) ($options['email'] ?? '')));
        $password = (string) ($options['password'] ?? '');

        if ($name === '') {
            fwrite(STDOUT, "Super Admin Full Name: ");
            $name = trim((string) fgets(STDIN));
        }
        if ($email === '') {
            fwrite(STDOUT, "Super Admin Email: ");
            $email = strtolower(trim((string) fgets(STDIN)));
        }
        if ($password === '') {
            fwrite(STDOUT, "Super Admin Strong Password (min 10 chars, upper, lower, digit, symbol): ");
            $password = rtrim((string) fgets(STDIN), "\r\n");
        }

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            fwrite(STDERR, "[ERROR] Valid full name and email are required.\n");
            return 1;
        }

        $pwErrors = PasswordPolicy::validate($password);
        if (!empty($pwErrors)) {
            fwrite(STDERR, "[ERROR] Weak password: " . implode(', ', $pwErrors) . "\n");
            return 1;
        }

        $dup = DB::fetchOne('SELECT id FROM users WHERE email = :e', ['e' => $email]);
        if ($dup !== null) {
            fwrite(STDERR, "[ERROR] Email already exists.\n");
            return 1;
        }

        $role = DB::fetchOne("SELECT id FROM roles WHERE slug = 'super_admin' LIMIT 1");
        if ($role === null) {
            fwrite(STDERR, "[ERROR] Roles not seeded. Run 'php bin/console db:seed' first.\n");
            return 1;
        }

        $now = utc_now();
        $userId = DB::transaction(static function () use ($name, $email, $password, $role, $now): int {
            $uid = DB::insert(
                'INSERT INTO users (organization_id, branch_id, full_name, email, password_hash, account_status, preferred_language, session_version, email_verified_at, created_at, updated_at)
                 VALUES (NULL, NULL, :name, :email, :hash, :st, :lang, 1, :ev, :ca, :ua)',
                [
                    'name' => $name,
                    'email' => $email,
                    'hash' => PasswordPolicy::hash($password),
                    'st' => 'active',
                    'lang' => 'en',
                    'ev' => $now,
                    'ca' => $now,
                    'ua' => $now,
                ]
            );

            DB::insert(
                'INSERT INTO user_roles (user_id, role_id, organization_id, branch_id, created_at) VALUES (:u, :r, NULL, NULL, :ts)',
                ['u' => $uid, 'r' => (int) $role['id'], 'ts' => $now]
            );

            DB::insert(
                'INSERT INTO system_flags (flag_key, flag_value, updated_at) VALUES (:k, :v, :ts)',
                ['k' => 'super_admin_initialized', 'v' => '1', 'ts' => $now]
            );

            return $uid;
        });

        AuditLogger::log('platform.super_admin_initialized', null, $userId, 'user', $userId, [
            'role' => 'super_admin',
        ]);

        fwrite(STDOUT, "[OK] Platform Super Admin created (User ID: {$userId}). Initial setup is now locked.\n");
        return 0;
    }
}
