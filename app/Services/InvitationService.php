<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Helpers\Config;
use App\Integrations\SystemSmtpMailer;
use App\Security\AuditLogger;
use App\Security\PasswordPolicy;
use DomainException;

final class InvitationService
{
    private const ALLOWED_STAFF_ROLES = ['branch_manager', 'admin_staff', 'teacher', 'assistant_teacher', 'finance'];

    /**
     * Method A & B: Creates a cryptographically secure, hashed invitation for staff/teacher OR parent.
     *
     * @param array<string, mixed> $metadata Optional class_ids or guardian_id + student_ids
     * @return array{invitation_id:int,raw_token:string}
     */
    public static function createInvitation(
        int $organizationId,
        int $invitedByUserId,
        string $roleSlug,
        string $fullName,
        string $email,
        ?int $branchId = null,
        array $metadata = [],
        bool $createPendingAccount = false
    ): array {
        $cleanEmail = strtolower(trim($email));
        $cleanName = trim($fullName);

        if ($cleanName === '' || !filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException(t('validation.email'));
        }

        // Prevent privilege escalation via invitations
        if ($roleSlug === 'super_admin' || $roleSlug === 'owner') {
            throw new DomainException('Cannot invite Super Admin or Owner via standard invitations.');
        }
        if ($roleSlug !== 'parent' && !in_array($roleSlug, self::ALLOWED_STAFF_ROLES, true)) {
            throw new DomainException('Invalid invitation role.');
        }

        $role = DB::fetchOne('SELECT id FROM roles WHERE slug = :s', ['s' => $roleSlug]);
        if ($role === null) {
            throw new DomainException('Role not found.');
        }

        // Validate branch belongs to same organization
        if ($branchId !== null) {
            $branch = DB::fetchOne('SELECT id FROM branches WHERE id = :b AND organization_id = :o', [
                'b' => $branchId,
                'o' => $organizationId,
            ]);
            if ($branch === null) {
                throw new DomainException('Invalid branch for organization.');
            }
        }

        $existingUser = DB::fetchOne('SELECT id, organization_id FROM users WHERE email = :e', ['e' => $cleanEmail]);
        if ($existingUser !== null && (int) $existingUser['organization_id'] !== $organizationId) {
            throw new DomainException('This email is already registered with another organization.');
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $now = utc_now();
        $expiresAt = gmdate('Y-m-d H:i:s', time() + (48 * 3600));

        $invId = DB::transaction(static function () use (
            $organizationId, $invitedByUserId, $role, $roleSlug, $branchId, $cleanName, $cleanEmail,
            $tokenHash, $metadata, $now, $expiresAt, $createPendingAccount, $existingUser
        ): int {
            // Optional Method A: pre-create user in invitation_pending state with unusable random password
            if ($createPendingAccount && $existingUser === null && $roleSlug !== 'parent') {
                $pendingUserId = DB::insert(
                    'INSERT INTO users (organization_id, branch_id, full_name, email, password_hash, account_status, preferred_language, session_version, created_at, updated_at)
                     VALUES (:oid, :bid, :name, :email, :hash, :st, :lang, 1, :ca, :ua)',
                    [
                        'oid' => $organizationId,
                        'bid' => $branchId,
                        'name' => $cleanName,
                        'email' => $cleanEmail,
                        'hash' => PasswordPolicy::hash(bin2hex(random_bytes(24))),
                        'st' => 'invitation_pending',
                        'lang' => 'en',
                        'ca' => $now,
                        'ua' => $now,
                    ]
                );
                DB::insert(
                    'INSERT INTO user_roles (user_id, role_id, organization_id, branch_id, created_at) VALUES (:u, :r, :o, :b, :ts)',
                    ['u' => $pendingUserId, 'r' => (int) $role['id'], 'o' => $organizationId, 'b' => $branchId, 'ts' => $now]
                );
                $metadata['pending_user_id'] = $pendingUserId;
            }

            return DB::insert(
                'INSERT INTO invitations (organization_id, invited_by, role_id, branch_id, full_name, email, token_hash, metadata, status, expires_at, created_at)
                 VALUES (:oid, :iby, :rid, :bid, :name, :email, :th, :meta, :st, :exp, :ca)',
                [
                    'oid' => $organizationId,
                    'iby' => $invitedByUserId,
                    'rid' => (int) $role['id'],
                    'bid' => $branchId,
                    'name' => $cleanName,
                    'email' => $cleanEmail,
                    'th' => $tokenHash,
                    'meta' => safe_json($metadata),
                    'st' => 'pending',
                    'exp' => $expiresAt,
                    'ca' => $now,
                ]
            );
        });

        $inviteUrl = Config::get('app.url', 'http://localhost:8079') . '/invite/accept?token=' . urlencode($rawToken);
        SystemSmtpMailer::send(
            $cleanEmail,
            $cleanName,
            'KindyManage MY Invitation / 邀请加入 KindyManage MY',
            '<p>Hello ' . e($cleanName) . ',</p><p>You have been invited to join KindyManage MY. Open this one-time link to activate your account:</p><p><a href="' . e($inviteUrl) . '">' . e($inviteUrl) . '</a></p>'
        );

        AuditLogger::log('account.invitation_created', $organizationId, $invitedByUserId, 'invitation', $invId, [
            'account_type' => $roleSlug,
            'role' => $roleSlug,
            'invitation_status' => 'pending',
        ]);

        return ['invitation_id' => $invId, 'raw_token' => $rawToken];
    }

    /** @return array<string, mixed> */
    public static function findValidInvitation(string $rawToken): array
    {
        $hash = hash('sha256', $rawToken);
        $inv = DB::fetchOne(
            'SELECT i.*, r.slug AS role_slug, r.name AS role_name, o.name AS organization_name
             FROM invitations i
             INNER JOIN roles r ON r.id = i.role_id
             INNER JOIN organizations o ON o.id = i.organization_id
             WHERE i.token_hash = :th LIMIT 1',
            ['th' => $hash]
        );

        if ($inv === null || $inv['status'] !== 'pending' || strtotime((string) $inv['expires_at']) < time()) {
            throw new DomainException('Invitation link is invalid, revoked, or expired.');
        }

        return $inv;
    }

    /**
     * Accepts an invitation. Role, organization, email, and guardian student links come ONLY
     * from the server-side invitation record (ignoring any client-supplied overrides).
     */
    public static function acceptInvitation(string $rawToken, string $password, string $confirmPassword, string $preferredLanguage = 'en'): int
    {
        if ($password !== $confirmPassword) {
            throw new DomainException(t('validation.password_mismatch'));
        }
        $pwErrors = PasswordPolicy::validate($password);
        if (!empty($pwErrors)) {
            throw new DomainException(t($pwErrors[0]));
        }

        $inv = self::findValidInvitation($rawToken);
        $meta = json_decode((string) ($inv['metadata'] ?? '{}'), true) ?: [];
        $now = utc_now();
        $orgId = (int) $inv['organization_id'];
        $branchId = $inv['branch_id'] !== null ? (int) $inv['branch_id'] : null;
        $roleId = (int) $inv['role_id'];
        $roleSlug = (string) $inv['role_slug'];
        $email = (string) $inv['email'];
        $lang = in_array($preferredLanguage, ['en', 'zh-CN'], true) ? $preferredLanguage : 'en';

        $userId = DB::transaction(static function () use ($inv, $meta, $now, $orgId, $branchId, $roleId, $roleSlug, $email, $password, $lang): int {
            $existing = DB::fetchOne('SELECT id, organization_id FROM users WHERE email = :e', ['e' => $email]);
            if ($existing !== null) {
                if ((int) $existing['organization_id'] !== $orgId) {
                    throw new DomainException('Email belongs to another organization.');
                }
                $uid = (int) $existing['id'];
                DB::execute(
                    'UPDATE users SET password_hash = :h, account_status = :st, preferred_language = :lang, email_verified_at = :ev, updated_at = :ua WHERE id = :id',
                    [
                        'h' => PasswordPolicy::hash($password),
                        'st' => 'active',
                        'lang' => $lang,
                        'ev' => $now,
                        'ua' => $now,
                        'id' => $uid,
                    ]
                );
            } else {
                $uid = DB::insert(
                    'INSERT INTO users (organization_id, branch_id, full_name, email, password_hash, account_status, preferred_language, session_version, email_verified_at, created_at, updated_at)
                     VALUES (:oid, :bid, :name, :email, :hash, :st, :lang, 1, :ev, :ca, :ua)',
                    [
                        'oid' => $orgId,
                        'bid' => $branchId,
                        'name' => (string) $inv['full_name'],
                        'email' => $email,
                        'hash' => PasswordPolicy::hash($password),
                        'st' => 'active',
                        'lang' => $lang,
                        'ev' => $now,
                        'ca' => $now,
                        'ua' => $now,
                    ]
                );

                DB::insert(
                    'INSERT INTO user_roles (user_id, role_id, organization_id, branch_id, created_at) VALUES (:u, :r, :o, :b, :ts)',
                    ['u' => $uid, 'r' => $roleId, 'o' => $orgId, 'b' => $branchId, 'ts' => $now]
                );
            }

            // Assign pre-selected classes for teacher if present in invitation metadata
            if (in_array($roleSlug, ['teacher', 'assistant_teacher'], true) && !empty($meta['class_ids']) && is_array($meta['class_ids'])) {
                foreach ($meta['class_ids'] as $cid) {
                    $classRow = DB::fetchOne('SELECT id FROM classes WHERE id = :c AND organization_id = :o', [
                        'c' => (int) $cid,
                        'o' => $orgId,
                    ]);
                    if ($classRow !== null) {
                        $existsCt = DB::fetchOne('SELECT id FROM class_teachers WHERE class_id = :c AND teacher_user_id = :t', [
                            'c' => (int) $cid,
                            't' => $uid,
                        ]);
                        if ($existsCt === null) {
                            DB::insert(
                                'INSERT INTO class_teachers (organization_id, class_id, teacher_user_id, is_lead, created_at) VALUES (:o, :c, :t, 1, :ts)',
                                ['o' => $orgId, 'c' => (int) $cid, 't' => $uid, 'ts' => $now]
                            );
                        }
                    }
                }
            }

            // Bind parent user strictly to authorized guardian record in the same org
            if ($roleSlug === 'parent' && !empty($meta['guardian_id'])) {
                $guardian = DB::fetchOne(
                    'SELECT id FROM guardians WHERE id = :g AND organization_id = :o',
                    ['g' => (int) $meta['guardian_id'], 'o' => $orgId]
                );
                if ($guardian !== null) {
                    DB::execute(
                        'UPDATE guardians SET user_id = :u, preferred_language = :lang, updated_at = :ua WHERE id = :g AND organization_id = :o',
                        ['u' => $uid, 'lang' => $lang, 'ua' => $now, 'g' => (int) $guardian['id'], 'o' => $orgId]
                    );
                }
            }

            DB::execute(
                'UPDATE invitations SET status = :st, accepted_at = :ts WHERE id = :id',
                ['st' => 'accepted', 'ts' => $now, 'id' => (int) $inv['id']]
            );

            return $uid;
        });

        AuditLogger::log('account.invitation_accepted', $orgId, $userId, 'invitation', (int) $inv['id'], [
            'role' => $roleSlug,
            'activation_status' => 'active',
        ]);

        return $userId;
    }

    public static function revokeInvitation(int $invitationId, int $organizationId, int $actorUserId): void
    {
        $updated = DB::execute(
            "UPDATE invitations SET status = 'revoked', revoked_at = :ts WHERE id = :id AND organization_id = :oid AND status = 'pending'",
            ['ts' => utc_now(), 'id' => $invitationId, 'oid' => $organizationId]
        );
        if ($updated === 0) {
            throw new DomainException('Pending invitation not found.');
        }

        AuditLogger::log('account.invitation_revoked', $organizationId, $actorUserId, 'invitation', $invitationId);
    }
}
