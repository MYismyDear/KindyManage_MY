<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Helpers\I18n;
use App\Security\AuditLogger;
use App\Security\FileStorage;
use DomainException;

final class OrganizationService
{
    /** @return array<string, mixed> */
    public static function getDetails(int $organizationId): array
    {
        $org = DB::fetchOne(
            'SELECT o.*, os.default_language, os.logo_path, os.operating_hours, os.school_calendar, os.onboarding_completed
             FROM organizations o
             LEFT JOIN organization_settings os ON os.organization_id = o.id
             WHERE o.id = :oid LIMIT 1',
            ['oid' => $organizationId]
        );
        if ($org === null) {
            throw new DomainException(t('error.not_found'));
        }
        return $org;
    }

    public static function updateProfile(int $organizationId, int $actorUserId, array $input, ?array $logoFile = null): void
    {
        $name = trim((string) ($input['name'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $phone = trim((string) ($input['phone'] ?? ''));
        $address = trim((string) ($input['address'] ?? ''));
        $defaultLang = (string) ($input['default_language'] ?? 'en');
        $timezone = trim((string) ($input['timezone'] ?? 'Asia/Kuala_Lumpur'));
        $operatingHours = trim((string) ($input['operating_hours'] ?? ''));
        $schoolCalendar = trim((string) ($input['school_calendar'] ?? ''));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || $address === '') {
            throw new DomainException(t('validation.required'));
        }
        if (!I18n::isSupported($defaultLang)) {
            $defaultLang = 'en';
        }
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            $timezone = 'Asia/Kuala_Lumpur';
        }

        $logoPath = null;
        if ($logoFile !== null && ($logoFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $stored = FileStorage::storeUploadedFile($logoFile, $organizationId, 'logos', false);
            $logoPath = $stored['relative_path'];
        }

        $now = utc_now();
        DB::transaction(static function () use ($organizationId, $name, $email, $phone, $address, $timezone, $defaultLang, $operatingHours, $schoolCalendar, $logoPath, $now): void {
            DB::execute(
                'UPDATE organizations SET name = :name, email = :email, phone = :phone, address = :addr, timezone = :tz, updated_at = :ua WHERE id = :oid',
                ['name' => $name, 'email' => $email, 'phone' => $phone, 'addr' => $address, 'tz' => $timezone, 'ua' => $now, 'oid' => $organizationId]
            );

            $sql = 'UPDATE organization_settings SET default_language = :lang, operating_hours = :hours, school_calendar = :cal, onboarding_completed = 1, updated_at = :ua';
            $params = [
                'lang' => $defaultLang,
                'hours' => $operatingHours !== '' ? $operatingHours : null,
                'cal' => $schoolCalendar !== '' ? $schoolCalendar : null,
                'ua' => $now,
                'oid' => $organizationId,
            ];
            if ($logoPath !== null) {
                $sql .= ', logo_path = :logo';
                $params['logo'] = $logoPath;
            }
            $sql .= ' WHERE organization_id = :oid';
            DB::execute($sql, $params);
        });

        AuditLogger::log('organization.settings_updated', $organizationId, $actorUserId, 'organization', $organizationId, [
            'default_language' => $defaultLang,
        ]);
    }

    public static function completeOnboarding(int $organizationId, int $actorUserId): void
    {
        DB::execute(
            'UPDATE organization_settings SET onboarding_completed = 1, updated_at = :ua WHERE organization_id = :oid',
            ['ua' => utc_now(), 'oid' => $organizationId]
        );
        AuditLogger::log('organization.onboarding_completed', $organizationId, $actorUserId, 'organization', $organizationId);
    }

    /** @return list<array<string, mixed>> */
    public static function listBranches(int $organizationId): array
    {
        return DB::fetchAll(
            'SELECT * FROM branches WHERE organization_id = :oid ORDER BY is_default DESC, name ASC',
            ['oid' => $organizationId]
        );
    }

    public static function createBranch(int $organizationId, int $actorUserId, array $input): int
    {
        SubscriptionService::assertCanAddBranch($organizationId);

        $name = trim((string) ($input['name'] ?? ''));
        $address = trim((string) ($input['address'] ?? ''));
        $phone = trim((string) ($input['phone'] ?? ''));
        if ($name === '' || $address === '') {
            throw new DomainException(t('validation.required'));
        }

        $now = utc_now();
        $branchId = DB::insert(
            "INSERT INTO branches (organization_id, name, address, phone, is_default, status, created_at, updated_at)
             VALUES (:oid, :name, :addr, :phone, 0, 'active', :ca, :ua)",
            ['oid' => $organizationId, 'name' => $name, 'addr' => $address, 'phone' => $phone, 'ca' => $now, 'ua' => $now]
        );

        AuditLogger::log('branch.created', $organizationId, $actorUserId, 'branch', $branchId, ['name' => $name]);
        return $branchId;
    }
}
