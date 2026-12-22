<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Helpers\Config;
use App\Helpers\I18n;
use App\Integrations\SystemSmtpMailer;
use App\Security\AuditLogger;
use App\Security\PasswordPolicy;
use DomainException;

final class OrganizationRegistrationService
{
    /**
     * Atomically registers a new kindergarten organization and its initial Owner user.
     * Public registration NEVER accepts a role override or creates a Super Admin.
     *
     * @param array<string, mixed> $input
     * @return array{organization_id:int,user_id:int,branch_id:int,verification_token:string}
     */
    public static function register(array $input, string $ipAddress = '127.0.0.1'): array
    {
        $orgName = trim((string) ($input['organization_name'] ?? ''));
        $ownerName = trim((string) ($input['owner_name'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $phone = trim((string) ($input['phone'] ?? ''));
        $regNo = strtoupper(trim((string) ($input['registration_no'] ?? '')));
        $address = trim((string) ($input['address'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $passwordConfirm = (string) ($input['password_confirmation'] ?? '');
        $language = (string) ($input['preferred_language'] ?? 'en');
        $acceptTerms = !empty($input['accept_terms']);

        if ($orgName === '' || $ownerName === '' || $email === '' || $phone === '' || $regNo === '' || $address === '') {
            throw new DomainException(t('validation.required'));
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException(t('validation.email'));
        }
        if (!$acceptTerms) {
            throw new DomainException(t('validation.terms_required'));
        }
        if ($password !== $passwordConfirm) {
            throw new DomainException(t('validation.password_mismatch'));
        }
        $pwErrors = PasswordPolicy::validate($password);
        if (!empty($pwErrors)) {
            throw new DomainException(t($pwErrors[0]));
        }
        if (!I18n::isSupported($language)) {
            $language = 'en';
        }

        $dupOrg = DB::fetchOne('SELECT id FROM organizations WHERE registration_no = :r', ['r' => $regNo]);
        $dupUser = DB::fetchOne('SELECT id FROM users WHERE email = :e', ['e' => $email]);
        if ($dupOrg !== null || $dupUser !== null) {
            throw new DomainException(t('org.duplicate'));
        }

        $ownerRole = DB::fetchOne("SELECT id FROM roles WHERE slug = 'owner' LIMIT 1");
        $starterPlan = DB::fetchOne("SELECT id FROM subscription_plans WHERE slug = 'starter' LIMIT 1");
        if ($ownerRole === null || $starterPlan === null) {
            throw new DomainException('System roles or subscription plans are not initialized.');
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $now = utc_now();
        $trialDays = max(1, (int) Config::get('app.trial_days', 14));
        $trialEnds = gmdate('Y-m-d H:i:s', time() + ($trialDays * 86400));
        $verifyExpires = gmdate('Y-m-d H:i:s', time() + 86400);

        $result = DB::transaction(static function () use (
            $orgName, $regNo, $email, $phone, $address, $ownerName, $password, $language,
            $ownerRole, $starterPlan, $tokenHash, $now, $trialEnds, $verifyExpires, $ipAddress
        ): array {
            $orgId = DB::insert(
                'INSERT INTO organizations (name, registration_no, email, phone, address, status, timezone, created_at, updated_at)
                 VALUES (:name, :reg, :email, :phone, :addr, :status, :tz, :ca, :ua)',
                [
                    'name' => $orgName,
                    'reg' => $regNo,
                    'email' => $email,
                    'phone' => $phone,
                    'addr' => $address,
                    'status' => 'active',
                    'tz' => 'Asia/Kuala_Lumpur',
                    'ca' => $now,
                    'ua' => $now,
                ]
            );

            $branchId = DB::insert(
                'INSERT INTO branches (organization_id, name, address, phone, is_default, status, created_at, updated_at)
                 VALUES (:oid, :name, :addr, :phone, 1, :status, :ca, :ua)',
                [
                    'oid' => $orgId,
                    'name' => 'Main Campus / 总院',
                    'addr' => $address,
                    'phone' => $phone,
                    'status' => 'active',
                    'ca' => $now,
                    'ua' => $now,
                ]
            );

            DB::insert(
                'INSERT INTO organization_settings (organization_id, default_language, operating_hours, onboarding_completed, created_at, updated_at)
                 VALUES (:oid, :lang, :hours, 0, :ca, :ua)',
                [
                    'oid' => $orgId,
                    'lang' => $language,
                    'hours' => safe_json(['mon_fri' => '07:30 - 18:00', 'sat' => 'Closed']),
                    'ca' => $now,
                    'ua' => $now,
                ]
            );

            DB::insert(
                'INSERT INTO subscriptions (organization_id, plan_id, billing_cycle, status, payment_status, trial_ends_at, current_period_start, current_period_end, created_at, updated_at)
                 VALUES (:oid, :pid, :cycle, :status, :pstatus, :trial_end, :start, :end, :ca, :ua)',
                [
                    'oid' => $orgId,
                    'pid' => (int) $starterPlan['id'],
                    'cycle' => 'monthly',
                    'status' => 'trialing',
                    'pstatus' => 'trial',
                    'trial_end' => $trialEnds,
                    'start' => $now,
                    'end' => $trialEnds,
                    'ca' => $now,
                    'ua' => $now,
                ]
            );

            $userId = DB::insert(
                'INSERT INTO users (organization_id, branch_id, full_name, email, phone, password_hash, account_status, preferred_language, session_version, created_at, updated_at)
                 VALUES (:oid, :bid, :name, :email, :phone, :hash, :status, :lang, 1, :ca, :ua)',
                [
                    'oid' => $orgId,
                    'bid' => $branchId,
                    'name' => $ownerName,
                    'email' => $email,
                    'phone' => $phone,
                    'hash' => PasswordPolicy::hash($password),
                    'status' => 'pending_verification',
                    'lang' => $language,
                    'ca' => $now,
                    'ua' => $now,
                ]
            );

            DB::insert(
                'INSERT INTO user_roles (user_id, role_id, organization_id, branch_id, created_at)
                 VALUES (:uid, :rid, :oid, :bid, :ts)',
                [
                    'uid' => $userId,
                    'rid' => (int) $ownerRole['id'],
                    'oid' => $orgId,
                    'bid' => $branchId,
                    'ts' => $now,
                ]
            );

            DB::insert(
                'INSERT INTO pdpa_consents (organization_id, user_id, policy_version, purpose, consented_at, ip_address)
                 VALUES (:oid, :uid, :ver, :purpose, :ts, :ip)',
                [
                    'oid' => $orgId,
                    'uid' => $userId,
                    'ver' => '2026.1',
                    'purpose' => 'organization_registration_and_processing',
                    'ts' => $now,
                    'ip' => $ipAddress,
                ]
            );

            DB::insert(
                'INSERT INTO email_verifications (user_id, token_hash, expires_at, created_at)
                 VALUES (:uid, :th, :exp, :ca)',
                [
                    'uid' => $userId,
                    'th' => $tokenHash,
                    'exp' => $verifyExpires,
                    'ca' => $now,
                ]
            );

            return [
                'organization_id' => $orgId,
                'user_id' => $userId,
                'branch_id' => $branchId,
            ];
        });

        AuditLogger::log('account.organization_registered', $result['organization_id'], $result['user_id'], 'organization', $result['organization_id'], [
            'account_type' => 'owner',
            'role' => 'owner',
            'verification_status' => 'pending',
        ]);

        self::sendVerificationEmail($email, $ownerName, $rawToken, $language);

        return $result + ['verification_token' => $rawToken];
    }

    public static function sendVerificationEmail(string $email, string $name, string $rawToken, string $lang = 'en'): void
    {
        $verifyUrl = Config::get('app.url', 'http://localhost:8079') . '/verify-email?token=' . urlencode($rawToken);
        $subject = $lang === 'zh-CN'
            ? '请验证您的 KindyManage MY 账户邮箱'
            : 'Verify your KindyManage MY email address';
        $body = $lang === 'zh-CN'
            ? '<p>您好 ' . e($name) . '，</p><p>感谢注册 KindyManage MY。请点击以下链接验证您的邮箱（24小时内有效）：</p><p><a href="' . e($verifyUrl) . '">' . e($verifyUrl) . '</a></p>'
            : '<p>Hello ' . e($name) . ',</p><p>Thank you for registering with KindyManage MY. Please verify your email within 24 hours:</p><p><a href="' . e($verifyUrl) . '">' . e($verifyUrl) . '</a></p>';

        SystemSmtpMailer::send($email, $name, $subject, $body);
    }
}
