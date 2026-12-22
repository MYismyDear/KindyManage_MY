<?php

declare(strict_types=1);

namespace App\Security;

use RuntimeException;

/**
 * Holds authenticated user identity and server-resolved tenant context.
 * NEVER populated from browser-submitted organization_id or role parameters.
 */
final class TenantContext
{
    /** @var array<string, mixed>|null */
    private static ?array $user = null;

    /** @var list<string> */
    private static array $permissions = [];

    /** @var array<string, mixed>|null */
    private static ?array $userRole = null;

    public static function set(array $user, array $userRole, array $permissions): void
    {
        self::$user = $user;
        self::$userRole = $userRole;
        self::$permissions = $permissions;
    }

    public static function clear(): void
    {
        self::$user = null;
        self::$userRole = null;
        self::$permissions = [];
    }

    public static function isAuthenticated(): bool
    {
        return self::$user !== null;
    }

    public static function user(): array
    {
        if (self::$user === null) {
            throw new RuntimeException('No authenticated user in context.');
        }
        return self::$user;
    }

    public static function userId(): int
    {
        return (int) self::user()['id'];
    }

    public static function organizationId(): ?int
    {
        $orgId = self::user()['organization_id'] ?? null;
        return $orgId !== null ? (int) $orgId : null;
    }

    public static function requireOrganizationId(): int
    {
        $orgId = self::organizationId();
        if ($orgId === null || $orgId <= 0) {
            throw new RuntimeException('Organization context is required.');
        }
        return $orgId;
    }

    public static function branchId(): ?int
    {
        $branchId = self::$userRole['branch_id'] ?? self::user()['branch_id'] ?? null;
        return $branchId !== null ? (int) $branchId : null;
    }

    public static function roleSlug(): string
    {
        return (string) (self::$userRole['role_slug'] ?? '');
    }

    public static function isSuperAdmin(): bool
    {
        return self::roleSlug() === 'super_admin' && self::organizationId() === null;
    }

    public static function hasPermission(string $permission): bool
    {
        if (self::isSuperAdmin() && str_starts_with($permission, 'platform.')) {
            return true;
        }
        if (self::roleSlug() === 'owner' && !str_starts_with($permission, 'platform.')) {
            return true;
        }
        return in_array($permission, self::$permissions, true);
    }
}
