<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Helpers\Crypto;
use App\Security\AuditLogger;
use App\Security\FileStorage;
use DomainException;

final class StudentService
{
    public static function create(int $organizationId, int $actorUserId, array $input, ?array $photoFile = null): int
    {
        SubscriptionService::assertCanAddStudent($organizationId);

        $branchId = DB::assertPositiveInt($input['branch_id'] ?? 0, 'branch_id');
        $fullName = trim((string) ($input['full_name'] ?? ''));
        $dob = trim((string) ($input['date_of_birth'] ?? ''));
        $gender = strtolower(trim((string) ($input['gender'] ?? '')));
        $enrollDate = trim((string) ($input['enrollment_date'] ?? gmdate('Y-m-d')));
        $medicalNotes = trim((string) ($input['medical_notes'] ?? ''));
        $emergencyContact = trim((string) ($input['emergency_contact'] ?? ''));
        $classId = !empty($input['class_id']) ? (int) $input['class_id'] : null;

        if ($fullName === '' || $dob === '' || !in_array($gender, ['male', 'female', 'other'], true)) {
            throw new DomainException(t('validation.required'));
        }

        $branch = DB::fetchOne('SELECT id FROM branches WHERE id = :b AND organization_id = :o', [
            'b' => $branchId,
            'o' => $organizationId,
        ]);
        if ($branch === null) {
            throw new DomainException('Invalid branch for this organization.');
        }

        $photoPath = null;
        if ($photoFile !== null && ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $stored = FileStorage::storeUploadedFile($photoFile, $organizationId, 'student_photos', false);
            $photoPath = $stored['relative_path'];
        }

        $code = self::generateStudentCode($organizationId);
        $now = utc_now();
        $medEnc = $medicalNotes !== '' ? Crypto::encrypt($medicalNotes) : null;

        $studentId = DB::transaction(static function () use (
            $organizationId, $branchId, $code, $fullName, $dob, $gender, $enrollDate, $medEnc, $emergencyContact, $photoPath, $classId, $now
        ): int {
            $sid = DB::insert(
                "INSERT INTO students (organization_id, branch_id, student_code, full_name, date_of_birth, gender, enrollment_date, medical_notes_enc, emergency_contact, photo_path, status, created_at, updated_at)
                 VALUES (:oid, :bid, :code, :name, :dob, :gender, :edate, :med, :ec, :photo, 'active', :ca, :ua)",
                [
                    'oid' => $organizationId,
                    'bid' => $branchId,
                    'code' => $code,
                    'name' => $fullName,
                    'dob' => $dob,
                    'gender' => $gender,
                    'edate' => $enrollDate,
                    'med' => $medEnc,
                    'ec' => $emergencyContact !== '' ? $emergencyContact : null,
                    'photo' => $photoPath,
                    'ca' => $now,
                    'ua' => $now,
                ]
            );

            if ($classId !== null) {
                $cls = DB::fetchOne('SELECT id FROM classes WHERE id = :c AND organization_id = :o', [
                    'c' => $classId,
                    'o' => $organizationId,
                ]);
                if ($cls !== null) {
                    DB::insert(
                        "INSERT INTO class_students (organization_id, class_id, student_id, assigned_at, status) VALUES (:o, :c, :s, :dt, 'active')",
                        ['o' => $organizationId, 'c' => $classId, 's' => $sid, 'dt' => gmdate('Y-m-d')]
                    );
                }
            }

            return $sid;
        });

        AuditLogger::log('student.created', $organizationId, $actorUserId, 'student', $studentId, [
            'student_code' => $code,
        ]);

        return $studentId;
    }

    public static function update(int $studentId, int $organizationId, int $actorUserId, array $input, ?array $photoFile = null): void
    {
        $student = TenantAccessService::requireStudent($studentId);

        $fullName = trim((string) ($input['full_name'] ?? $student['full_name']));
        $dob = trim((string) ($input['date_of_birth'] ?? $student['date_of_birth']));
        $gender = strtolower(trim((string) ($input['gender'] ?? $student['gender'])));
        $status = (string) ($input['status'] ?? $student['status']);
        $emergencyContact = trim((string) ($input['emergency_contact'] ?? (string) $student['emergency_contact']));

        if ($fullName === '' || !in_array($status, ['active', 'inactive', 'graduated', 'archived'], true)) {
            throw new DomainException(t('validation.required'));
        }

        $medEnc = $student['medical_notes_enc'];
        if (array_key_exists('medical_notes', $input)) {
            $notes = trim((string) $input['medical_notes']);
            $medEnc = $notes !== '' ? Crypto::encrypt($notes) : null;
        }

        $photoPath = $student['photo_path'];
        if ($photoFile !== null && ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $stored = FileStorage::storeUploadedFile($photoFile, $organizationId, 'student_photos', false);
            $photoPath = $stored['relative_path'];
        }

        DB::execute(
            'UPDATE students SET full_name = :name, date_of_birth = :dob, gender = :g, medical_notes_enc = :med, emergency_contact = :ec, photo_path = :photo, status = :st, updated_at = :ua
             WHERE id = :id AND organization_id = :oid',
            [
                'name' => $fullName,
                'dob' => $dob,
                'g' => $gender,
                'med' => $medEnc,
                'ec' => $emergencyContact !== '' ? $emergencyContact : null,
                'photo' => $photoPath,
                'st' => $status,
                'ua' => utc_now(),
                'id' => $studentId,
                'oid' => $organizationId,
            ]
        );

        AuditLogger::log('student.updated', $organizationId, $actorUserId, 'student', $studentId, ['status' => $status]);
    }

    public static function decryptMedicalNotes(?string $encrypted): string
    {
        if ($encrypted === null || $encrypted === '') {
            return '';
        }
        try {
            return Crypto::decrypt($encrypted);
        } catch (\Throwable) {
            return '';
        }
    }

    private static function generateStudentCode(int $organizationId): string
    {
        $year = gmdate('y');
        $row = DB::fetchOne('SELECT COUNT(*) AS cnt FROM students WHERE organization_id = :oid', ['oid' => $organizationId]);
        $seq = ((int) ($row['cnt'] ?? 0)) + 1;
        return sprintf('KM%s-%04d-%s', $year, $seq, strtoupper(bin2hex(random_bytes(2))));
    }
}
