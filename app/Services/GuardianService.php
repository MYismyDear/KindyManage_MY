<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Security\AuditLogger;
use DomainException;

final class GuardianService
{
    public static function createAndLink(int $organizationId, int $actorUserId, array $input): int
    {
        $fullName = trim((string) ($input['full_name'] ?? ''));
        $primaryEmail = strtolower(trim((string) ($input['primary_email'] ?? '')));
        $secondaryEmail = strtolower(trim((string) ($input['secondary_email'] ?? '')));
        $phone = trim((string) ($input['phone'] ?? ''));
        $langInput = (string) ($input['preferred_language'] ?? 'en');
        $preferredLang = in_array($langInput, ['en', 'zh-CN'], true) ? $langInput : 'en';
        $studentId = DB::assertPositiveInt($input['student_id'] ?? 0, 'student_id');
        $relationship = trim((string) ($input['relationship'] ?? 'Parent'));
        $isEmergency = !empty($input['is_emergency_contact']) ? 1 : 0;
        $canReceiveBilling = array_key_exists('can_receive_billing', $input) ? (!empty($input['can_receive_billing']) ? 1 : 0) : 1;

        if ($fullName === '' || !filter_var($primaryEmail, FILTER_VALIDATE_EMAIL) || $phone === '') {
            throw new DomainException(t('validation.required'));
        }

        // Ensure student belongs to the same organization
        $student = DB::fetchOne('SELECT id FROM students WHERE id = :s AND organization_id = :o', [
            's' => $studentId,
            'o' => $organizationId,
        ]);
        if ($student === null) {
            throw new DomainException(t('error.not_found'));
        }

        $now = utc_now();
        $guardianId = DB::transaction(static function () use (
            $organizationId, $fullName, $primaryEmail, $secondaryEmail, $phone, $preferredLang,
            $studentId, $relationship, $isEmergency, $canReceiveBilling, $now
        ): int {
            $existing = DB::fetchOne(
                'SELECT id FROM guardians WHERE organization_id = :oid AND primary_email = :email',
                ['oid' => $organizationId, 'email' => $primaryEmail]
            );

            if ($existing !== null) {
                $gid = (int) $existing['id'];
            } else {
                $gid = DB::insert(
                    'INSERT INTO guardians (organization_id, full_name, primary_email, secondary_email, phone, preferred_language, created_at, updated_at)
                     VALUES (:oid, :name, :pe, :se, :phone, :lang, :ca, :ua)',
                    [
                        'oid' => $organizationId,
                        'name' => $fullName,
                        'pe' => $primaryEmail,
                        'se' => $secondaryEmail !== '' ? $secondaryEmail : null,
                        'phone' => $phone,
                        'lang' => $preferredLang,
                        'ca' => $now,
                        'ua' => $now,
                    ]
                );
            }

            $linkExists = DB::fetchOne(
                'SELECT id FROM student_guardians WHERE student_id = :sid AND guardian_id = :gid',
                ['sid' => $studentId, 'gid' => $gid]
            );
            if ($linkExists === null) {
                DB::insert(
                    'INSERT INTO student_guardians (organization_id, student_id, guardian_id, relationship, is_emergency_contact, can_receive_billing, created_at)
                     VALUES (:oid, :sid, :gid, :rel, :ec, :bill, :ca)',
                    [
                        'oid' => $organizationId,
                        'sid' => $studentId,
                        'gid' => $gid,
                        'rel' => $relationship,
                        'ec' => $isEmergency,
                        'bill' => $canReceiveBilling,
                        'ca' => $now,
                    ]
                );
            }

            return $gid;
        });

        AuditLogger::log('guardian.linked', $organizationId, $actorUserId, 'guardian', $guardianId, [
            'student_id' => $studentId,
            'relationship' => $relationship,
        ]);

        return $guardianId;
    }

    /** @return array{invitation_id:int,raw_token:string} */
    public static function sendPortalInvitation(int $guardianId, int $organizationId, int $actorUserId): array
    {
        $guardian = DB::fetchOne(
            'SELECT * FROM guardians WHERE id = :id AND organization_id = :oid LIMIT 1',
            ['id' => $guardianId, 'oid' => $organizationId]
        );
        if ($guardian === null) {
            throw new DomainException(t('error.not_found'));
        }

        $linkedStudents = DB::fetchAll(
            'SELECT student_id FROM student_guardians WHERE guardian_id = :gid AND organization_id = :oid',
            ['gid' => $guardianId, 'oid' => $organizationId]
        );
        $studentIds = array_map('intval', array_column($linkedStudents, 'student_id'));

        return InvitationService::createInvitation(
            $organizationId,
            $actorUserId,
            'parent',
            (string) $guardian['full_name'],
            (string) $guardian['primary_email'],
            null,
            ['guardian_id' => $guardianId, 'student_ids' => $studentIds],
            false
        );
    }

    /**
     * Malaysia PDPA data export for a parent's own authorized children only.
     * @return array<string, mixed>
     */
    public static function exportAuthorizedParentData(int $organizationId, int $userId): array
    {
        $guardian = DB::fetchOne(
            'SELECT id, full_name, primary_email, secondary_email, phone, preferred_language, created_at
             FROM guardians WHERE organization_id = :oid AND user_id = :uid LIMIT 1',
            ['oid' => $organizationId, 'uid' => $userId]
        );
        $students = TenantAccessService::authorizedStudentsForCurrentUser();
        $cleanStudents = [];
        foreach ($students as $st) {
            $cleanStudents[] = [
                'student_code' => $st['student_code'],
                'full_name' => $st['full_name'],
                'date_of_birth' => $st['date_of_birth'],
                'gender' => $st['gender'],
                'enrollment_date' => $st['enrollment_date'],
                'emergency_contact' => $st['emergency_contact'],
                'status' => $st['status'],
            ];
        }

        AuditLogger::log('pdpa.parent_data_exported', $organizationId, $userId, 'user', $userId);

        return [
            'exported_at_utc' => utc_now(),
            'guardian' => $guardian,
            'children' => $cleanStudents,
        ];
    }
}
