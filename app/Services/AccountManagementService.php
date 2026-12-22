<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Security\AuditLogger;
use DomainException;

final class AccountManagementService
{
    private const VALID_STATUSES = ['active', 'suspended', 'disabled', 'password_reset_required'];
    private const ASSIGNABLE_ROLES = ['branch_manager', 'admin_staff', 'teacher', 'assistant_teacher', 'finance', 'parent'];

    public static function changeStatus(int $targetUserId, int $organizationId, int $actorUserId, string $newStatus): void
    {
        if (!in_array($newStatus, self::VALID_STATUSES, true)) {
            throw new DomainException('Invalid account status.');
        }
        if ($targetUserId === $actorUserId && in_array($newStatus, ['suspended', 'disabled'], true)) {
            throw new DomainException('You cannot suspend or disable your own account.');
        }

        $target = self::requireOrgUser($targetUserId, $organizationId);
        $now = utc_now();

        DB::execute(
            'UPDATE users SET account_status = :st, session_version = session_version + 1, updated_at = :ua WHERE id = :id AND organization_id = :oid',
            ['st' => $newStatus, 'ua' => $now, 'id' => $targetUserId, 'oid' => $organizationId]
        );

        AuditLogger::log('account.status_changed', $organizationId, $actorUserId, 'user', $targetUserId, [
            'from_status' => $target['account_status'],
            'to_status' => $newStatus,
        ]);
    }

    public static function changeRoleAndBranch(int $targetUserId, int $organizationId, int $actorUserId, string $roleSlug, ?int $branchId): void
    {
        if (!in_array($roleSlug, self::ASSIGNABLE_ROLES, true)) {
            throw new DomainException('Role cannot be assigned here.');
        }
        $target = self::requireOrgUser($targetUserId, $organizationId);
        if ($target['role_slug'] === 'owner') {
            throw new DomainException('Organization owner role cannot be overwritten.');
        }

        $role = DB::fetchOne('SELECT id FROM roles WHERE slug = :s', ['s' => $roleSlug]);
        if ($role === null) {
            throw new DomainException('Role not found.');
        }

        if ($branchId !== null) {
            $branch = DB::fetchOne('SELECT id FROM branches WHERE id = :b AND organization_id = :o', [
                'b' => $branchId,
                'o' => $organizationId,
            ]);
            if ($branch === null) {
                throw new DomainException('Invalid branch.');
            }
        }

        $now = utc_now();
        DB::transaction(static function () use ($targetUserId, $organizationId, $role, $branchId, $now): void {
            DB::execute(
                'UPDATE users SET branch_id = :bid, session_version = session_version + 1, updated_at = :ua WHERE id = :id AND organization_id = :oid',
                ['bid' => $branchId, 'ua' => $now, 'id' => $targetUserId, 'oid' => $organizationId]
            );
            DB::execute(
                'UPDATE user_roles SET role_id = :rid, branch_id = :bid WHERE user_id = :uid AND organization_id = :oid',
                ['rid' => (int) $role['id'], 'bid' => $branchId, 'uid' => $targetUserId, 'oid' => $organizationId]
            );
        });

        AuditLogger::log('account.role_updated', $organizationId, $actorUserId, 'user', $targetUserId, [
            'from_role' => $target['role_slug'],
            'to_role' => $roleSlug,
            'branch_id' => $branchId,
        ]);
    }

    public static function revokeSessions(int $targetUserId, int $organizationId, int $actorUserId): void
    {
        self::requireOrgUser($targetUserId, $organizationId);
        DB::execute(
            'UPDATE users SET session_version = session_version + 1, updated_at = :ua WHERE id = :id AND organization_id = :oid',
            ['ua' => utc_now(), 'id' => $targetUserId, 'oid' => $organizationId]
        );
        AuditLogger::log('account.sessions_revoked', $organizationId, $actorUserId, 'user', $targetUserId);
    }

    /** @return array<string, mixed> */
    private static function requireOrgUser(int $targetUserId, int $organizationId): array
    {
        $row = DB::fetchOne(
            'SELECT u.*, r.slug AS role_slug
             FROM users u
             INNER JOIN user_roles ur ON ur.user_id = u.id
             INNER JOIN roles r ON r.id = ur.role_id
             WHERE u.id = :uid AND u.organization_id = :oid LIMIT 1',
            ['uid' => $targetUserId, 'oid' => $organizationId]
        );
        if ($row === null) {
            throw new DomainException(t('error.not_found'));
        }
        return $row;
    }
}
