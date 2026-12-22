<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Helpers\Config;
use App\Integrations\SystemSmtpMailer;
use App\Security\AuditLogger;
use App\Security\PasswordPolicy;
use App\Security\RateLimiter;
use App\Security\SessionManager;
use DomainException;

final class AuthService
{
    /**
     * @return array{status:string,user?:array<string,mixed>}
     */
    public static function attemptLogin(string $email, string $password, string $ipAddress, ?string $mfaCode = null): array
    {
        $cleanEmail = strtolower(trim($email));
        $limit = (array) Config::get('security.rate_limits.login', ['max_attempts' => 5, 'decay_seconds' => 900]);
        $throttleId = $ipAddress . '|' . $cleanEmail;

        if (RateLimiter::tooManyAttempts('login', $throttleId, (int) $limit['max_attempts'], (int) $limit['decay_seconds'])) {
            AuditLogger::log('auth.login_throttled', null, null, 'user', null, ['email' => $cleanEmail]);
            throw new DomainException(t('auth.too_many_attempts'));
        }

        $user = DB::fetchOne('SELECT * FROM users WHERE email = :e LIMIT 1', ['e' => $cleanEmail]);
        if ($user === null || !PasswordPolicy::verify($password, (string) $user['password_hash'])) {
            RateLimiter::hit('login', $throttleId);
            AuditLogger::log('auth.login_failed', $user['organization_id'] ?? null, $user['id'] ?? null, 'user', $user['id'] ?? null, ['email' => $cleanEmail]);
            throw new DomainException(t('auth.invalid_credentials'));
        }

        if (in_array($user['account_status'], ['suspended', 'disabled'], true)) {
            throw new DomainException(t('auth.account_inactive'));
        }

        if ($user['organization_id'] !== null) {
            $org = DB::fetchOne('SELECT status FROM organizations WHERE id = :id', ['id' => (int) $user['organization_id']]);
            if ($org === null || $org['status'] === 'suspended') {
                throw new DomainException(t('auth.org_suspended'));
            }
        }

        if (MfaService::isEnabledForUser((int) $user['id'])) {
            if ($mfaCode === null || trim($mfaCode) === '') {
                return ['status' => 'mfa_required', 'user' => $user];
            }
            if (!MfaService::verifyUserCode((int) $user['id'], $mfaCode)) {
                RateLimiter::hit('login', $throttleId);
                AuditLogger::log('auth.mfa_failed', $user['organization_id'] ? (int) $user['organization_id'] : null, (int) $user['id']);
                throw new DomainException(t('auth.mfa_invalid'));
            }
        }

        RateLimiter::clear('login', $throttleId);

        if (PasswordPolicy::needsRehash((string) $user['password_hash'])) {
            DB::execute('UPDATE users SET password_hash = :h, updated_at = :ts WHERE id = :id', [
                'h' => PasswordPolicy::hash($password),
                'ts' => utc_now(),
                'id' => (int) $user['id'],
            ]);
        }

        DB::execute('UPDATE users SET last_login_at = :ts WHERE id = :id', [
            'ts' => utc_now(),
            'id' => (int) $user['id'],
        ]);

        SessionManager::regenerate();
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['session_version'] = (int) $user['session_version'];
        $_SESSION['locale'] = (string) $user['preferred_language'];

        AuditLogger::log(
            'auth.login_success',
            $user['organization_id'] !== null ? (int) $user['organization_id'] : null,
            (int) $user['id'],
            'user',
            (int) $user['id']
        );

        return ['status' => 'authenticated', 'user' => $user];
    }

    public static function logout(?int $orgId, ?int $userId): void
    {
        if ($userId !== null) {
            AuditLogger::log('auth.logout', $orgId, $userId, 'user', $userId);
        }
        SessionManager::destroy();
    }

    public static function verifyEmailToken(string $rawToken): array
    {
        if (trim($rawToken) === '') {
            throw new DomainException(t('auth.verify_invalid'));
        }

        $tokenHash = hash('sha256', $rawToken);
        $record = DB::fetchOne(
            'SELECT ev.*, u.organization_id, u.account_status
             FROM email_verifications ev
             INNER JOIN users u ON u.id = ev.user_id
             WHERE ev.token_hash = :th LIMIT 1',
            ['th' => $tokenHash]
        );

        if ($record === null || $record['used_at'] !== null || strtotime((string) $record['expires_at']) < time()) {
            throw new DomainException(t('auth.verify_invalid'));
        }

        $now = utc_now();
        DB::transaction(static function () use ($record, $now): void {
            DB::execute('UPDATE email_verifications SET used_at = :ts WHERE id = :id', [
                'ts' => $now,
                'id' => (int) $record['id'],
            ]);
            $newStatus = $record['account_status'] === 'pending_verification' ? 'active' : $record['account_status'];
            DB::execute(
                'UPDATE users SET email_verified_at = :ts, account_status = :st, updated_at = :ua WHERE id = :uid',
                [
                    'ts' => $now,
                    'st' => $newStatus,
                    'ua' => $now,
                    'uid' => (int) $record['user_id'],
                ]
            );
        });

        AuditLogger::log(
            'account.email_verified',
            $record['organization_id'] !== null ? (int) $record['organization_id'] : null,
            (int) $record['user_id'],
            'user',
            (int) $record['user_id']
        );

        return $record;
    }

    public static function resendVerification(int $userId): string
    {
        $user = DB::fetchOne('SELECT * FROM users WHERE id = :id', ['id' => $userId]);
        if ($user === null) {
            throw new DomainException(t('error.not_found'));
        }

        $rawToken = bin2hex(random_bytes(32));
        $now = utc_now();
        DB::insert(
            'INSERT INTO email_verifications (user_id, token_hash, expires_at, created_at) VALUES (:uid, :th, :exp, :ca)',
            [
                'uid' => $userId,
                'th' => hash('sha256', $rawToken),
                'exp' => gmdate('Y-m-d H:i:s', time() + 86400),
                'ca' => $now,
            ]
        );

        OrganizationRegistrationService::sendVerificationEmail(
            (string) $user['email'],
            (string) $user['full_name'],
            $rawToken,
            (string) $user['preferred_language']
        );
        return $rawToken;
    }

    public static function requestPasswordReset(string $email, string $ipAddress): ?string
    {
        $cleanEmail = strtolower(trim($email));
        $limit = (array) Config::get('security.rate_limits.password_reset', ['max_attempts' => 5, 'decay_seconds' => 900]);
        if (RateLimiter::tooManyAttempts('pw_reset', $ipAddress . '|' . $cleanEmail, (int) $limit['max_attempts'], (int) $limit['decay_seconds'])) {
            return null;
        }
        RateLimiter::hit('pw_reset', $ipAddress . '|' . $cleanEmail);

        $user = DB::fetchOne('SELECT * FROM users WHERE email = :e LIMIT 1', ['e' => $cleanEmail]);
        if ($user === null || in_array($user['account_status'], ['disabled', 'suspended'], true)) {
            return null; // Generic response preserves account privacy
        }

        $rawToken = bin2hex(random_bytes(32));
        $now = utc_now();
        DB::insert(
            'INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (:uid, :th, :exp, :ca)',
            [
                'uid' => (int) $user['id'],
                'th' => hash('sha256', $rawToken),
                'exp' => gmdate('Y-m-d H:i:s', time() + 3600),
                'ca' => $now,
            ]
        );

        $resetUrl = Config::get('app.url', 'http://localhost:8079') . '/reset-password?token=' . urlencode($rawToken);
        $lang = (string) $user['preferred_language'];
        $subject = $lang === 'zh-CN' ? 'KindyManage MY 密码重置请求' : 'KindyManage MY Password Reset';
        $body = $lang === 'zh-CN'
            ? '<p>您好 ' . e($user['full_name']) . '，</p><p>请点击以下链接重置密码（1小时内有效）：</p><p><a href="' . e($resetUrl) . '">' . e($resetUrl) . '</a></p>'
            : '<p>Hello ' . e($user['full_name']) . ',</p><p>Click the link below to reset your password (valid for 1 hour):</p><p><a href="' . e($resetUrl) . '">' . e($resetUrl) . '</a></p>';

        SystemSmtpMailer::send((string) $user['email'], (string) $user['full_name'], $subject, $body);

        AuditLogger::log(
            'auth.password_reset_requested',
            $user['organization_id'] !== null ? (int) $user['organization_id'] : null,
            (int) $user['id'],
            'user',
            (int) $user['id']
        );

        return $rawToken;
    }

    public static function resetPassword(string $rawToken, string $newPassword, string $confirmPassword): void
    {
        if ($newPassword !== $confirmPassword) {
            throw new DomainException(t('validation.password_mismatch'));
        }
        $pwErrors = PasswordPolicy::validate($newPassword);
        if (!empty($pwErrors)) {
            throw new DomainException(t($pwErrors[0]));
        }

        $tokenHash = hash('sha256', $rawToken);
        $record = DB::fetchOne(
            'SELECT pr.*, u.email, u.full_name, u.organization_id, u.preferred_language
             FROM password_resets pr
             INNER JOIN users u ON u.id = pr.user_id
             WHERE pr.token_hash = :th LIMIT 1',
            ['th' => $tokenHash]
        );

        if ($record === null || $record['used_at'] !== null || strtotime((string) $record['expires_at']) < time()) {
            throw new DomainException(t('auth.verify_invalid'));
        }

        $now = utc_now();
        DB::transaction(static function () use ($record, $newPassword, $now): void {
            DB::execute('UPDATE password_resets SET used_at = :ts WHERE id = :id', [
                'ts' => $now,
                'id' => (int) $record['id'],
            ]);
            DB::execute(
                'UPDATE users SET password_hash = :h, session_version = session_version + 1, account_status = CASE WHEN account_status = "password_reset_required" THEN "active" ELSE account_status END, updated_at = :ua WHERE id = :uid',
                [
                    'h' => PasswordPolicy::hash($newPassword),
                    'ua' => $now,
                    'uid' => (int) $record['user_id'],
                ]
            );
        });

        SystemSmtpMailer::send(
            (string) $record['email'],
            (string) $record['full_name'],
            $record['preferred_language'] === 'zh-CN' ? '密码已更改通知' : 'Password Changed Notification',
            '<p>Your KindyManage MY password was recently changed. All active sessions have been signed out.</p>'
        );

        AuditLogger::log(
            'auth.password_reset_completed',
            $record['organization_id'] !== null ? (int) $record['organization_id'] : null,
            (int) $record['user_id'],
            'user',
            (int) $record['user_id']
        );
    }
}
