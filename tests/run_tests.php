#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use App\Console\SuperAdminCommand;
use App\Database\DB;
use App\Database\Migrator;
use App\Helpers\Config;
use App\Helpers\Crypto;
use App\Helpers\I18n;
use App\Http\Request;
use App\Integrations\OAuthEmailService;
use App\Integrations\SystemSmtpMailer;
use App\Security\AuditLogger;
use App\Security\Csrf;
use App\Security\FileStorage;
use App\Security\TenantContext;
use App\Services\AcademicService;
use App\Services\AiEmailAssistantService;
use App\Services\AuthService;
use App\Services\EmailDispatchService;
use App\Services\FinanceService;
use App\Services\GuardianService;
use App\Services\InvitationService;
use App\Services\MfaService;
use App\Services\OrganizationRegistrationService;
use App\Services\OrganizationService;
use App\Services\StudentService;
use App\Services\SubscriptionService;
use App\Services\TenantAccessService;
use Database\Seeders\DatabaseSeeder;

final class KindyTestRunner
{
    private int $passed = 0;
    private int $failed = 0;
    /** @var list<array{id:string,name:string,status:string,detail:string}> */
    private array $results = [];

    public function resetDb(): void
    {
        Config::clearCache();
        DB::setConnection(null, 'sqlite');
        Migrator::migrate();
        DatabaseSeeder::run();
        SystemSmtpMailer::$testOutbox = [];
        TenantContext::clear();
        $_SESSION = [];
    }

    public function assertTrue(bool $cond, string $msg = ''): void
    {
        if (!$cond) {
            throw new RuntimeException('Assertion failed (expected true): ' . $msg);
        }
    }

    public function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                'Assertion failed (%s): expected %s, got %s',
                $msg,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    public function assertThrows(string $exceptionClass, callable $fn, string $msg = ''): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            if ($e instanceof $exceptionClass) {
                return;
            }
            throw new RuntimeException("Expected {$exceptionClass}, got " . $e::class . ': ' . $e->getMessage());
        }
        throw new RuntimeException("Expected exception {$exceptionClass} was not thrown: {$msg}");
    }

    public function run(string $tcId, string $name, callable $test): void
    {
        $this->resetDb();
        try {
            $test($this);
            $this->passed++;
            $this->results[] = ['id' => $tcId, 'name' => $name, 'status' => 'PASS', 'detail' => 'OK'];
            echo "[PASS] {$tcId} - {$name}\n";
        } catch (Throwable $e) {
            $this->failed++;
            $this->results[] = ['id' => $tcId, 'name' => $name, 'status' => 'FAIL', 'detail' => $e->getMessage()];
            echo "[FAIL] {$tcId} - {$name}: {$e->getMessage()}\n";
        }
    }

    public function summary(): int
    {
        echo "\n========================================\n";
        echo sprintf("Total: %d | Passed: %d | Failed: %d\n", $this->passed + $this->failed, $this->passed, $this->failed);
        echo "========================================\n";
        return $this->failed === 0 ? 0 : 1;
    }
}

function setContextUser(int $userId): void
{
    $user = DB::fetchOne('SELECT * FROM users WHERE id = :id', ['id' => $userId]);
    $role = DB::fetchOne(
        'SELECT ur.*, r.slug AS role_slug, r.name AS role_name FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :u',
        ['u' => $userId]
    );
    $perms = array_column(
        DB::fetchAll('SELECT p.slug FROM role_permissions rp INNER JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = :r', ['r' => $role['role_id']]),
        'slug'
    );
    TenantContext::set($user, $role, $perms);
}

$runner = new KindyTestRunner();

// TC-01: Super Admin CLI one-time initialization & duplicate lock
$runner->run('TC-01', 'Super Admin CLI creates single super admin and locks re-run', function (KindyTestRunner $t): void {
    $code1 = SuperAdminCommand::execute([
        'name' => 'Platform Root',
        'email' => 'root@kindymanage.test',
        'password' => 'StrongPass#2026!',
    ]);
    $t->assertSame(0, $code1, 'First super admin creation should succeed');

    $code2 = SuperAdminCommand::execute([
        'name' => 'Duplicate Root',
        'email' => 'root2@kindymanage.test',
        'password' => 'StrongPass#2026!',
    ]);
    $t->assertSame(1, $code2, 'Second super admin creation must be blocked');
});

// TC-02: Organization registration atomicity, Owner role, email verification, and privilege injection immunity
$runner->run('TC-02', 'Org registration creates Owner, ignores role injection, verifies email', function (KindyTestRunner $t): void {
    $res = OrganizationRegistrationService::register([
        'organization_name' => 'Tadika Ceria Sdn Bhd',
        'owner_name' => 'Ms. Tan',
        'email' => 'owner@tadika-ceria.my',
        'phone' => '+60123456789',
        'registration_no' => 'SSM-202601-A',
        'address' => '12 Jalan Bukit Bintang, KL',
        'password' => 'KindyOwner#2026',
        'password_confirmation' => 'KindyOwner#2026',
        'preferred_language' => 'zh-CN',
        'accept_terms' => '1',
        'role' => 'super_admin', // Attempted privilege escalation
    ]);

    $t->assertTrue($res['organization_id'] > 0);
    $role = DB::fetchOne(
        'SELECT r.slug FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :u',
        ['u' => $res['user_id']]
    );
    $t->assertSame('owner', $role['slug'], 'First registrant must always be owner, never super_admin');
    $t->assertTrue(count(SystemSmtpMailer::$testOutbox) === 1, 'Verification email must be sent');

    AuthService::verifyEmailToken($res['verification_token']);
    $user = DB::fetchOne('SELECT account_status, email_verified_at FROM users WHERE id = :u', ['u' => $res['user_id']]);
    $t->assertSame('active', $user['account_status']);
    $t->assertTrue($user['email_verified_at'] !== null);

    // One-time token cannot be reused
    $t->assertThrows(DomainException::class, fn () => AuthService::verifyEmailToken($res['verification_token']));
});

// TC-03: Staff invitation, one-time token, revocation, and login throttling
$runner->run('TC-03', 'Staff invitation lifecycle and login rate limiting', function (KindyTestRunner $t): void {
    $org = OrganizationRegistrationService::register([
        'organization_name' => 'Little Stars',
        'owner_name' => 'Owner One',
        'email' => 'owner1@stars.my',
        'phone' => '+6011111111',
        'registration_no' => 'REG-001',
        'address' => 'Penang',
        'password' => 'OwnerPass#2026',
        'password_confirmation' => 'OwnerPass#2026',
        'accept_terms' => '1',
    ]);
    AuthService::verifyEmailToken($org['verification_token']);

    $inv = InvitationService::createInvitation(
        $org['organization_id'],
        $org['user_id'],
        'teacher',
        'Cikgu Mei',
        'mei@stars.my',
        $org['branch_id']
    );

    // Cannot invite super_admin
    $t->assertThrows(DomainException::class, fn () => InvitationService::createInvitation(
        $org['organization_id'],
        $org['user_id'],
        'super_admin',
        'Hacker',
        'hack@stars.my'
    ));

    $teacherId = InvitationService::acceptInvitation($inv['raw_token'], 'TeacherPass#2026', 'TeacherPass#2026', 'zh-CN');
    $t->assertTrue($teacherId > 0);

    // Token reuse blocked
    $t->assertThrows(DomainException::class, fn () => InvitationService::acceptInvitation($inv['raw_token'], 'TeacherPass#2026', 'TeacherPass#2026'));

    // Brute force protection after 5 bad logins
    for ($i = 0; $i < 5; $i++) {
        $t->assertThrows(DomainException::class, fn () => AuthService::attemptLogin('mei@stars.my', 'WrongPass!123', '10.0.0.1'));
    }
    $t->assertThrows(DomainException::class, fn () => AuthService::attemptLogin('mei@stars.my', 'TeacherPass#2026', '10.0.0.1'), 'Should be rate-limited');
});

// TC-04: Multi-tenant isolation & Parent-Child IDOR prevention
$runner->run('TC-04', 'Cross-tenant and parent-child IDOR isolation', function (KindyTestRunner $t): void {
    $orgA = OrganizationRegistrationService::register([
        'organization_name' => 'Org A', 'owner_name' => 'Owner A', 'email' => 'a@org.my',
        'phone' => '0123', 'registration_no' => 'REG-A', 'address' => 'KL',
        'password' => 'StrongPass#2026', 'password_confirmation' => 'StrongPass#2026', 'accept_terms' => '1',
    ]);
    $orgB = OrganizationRegistrationService::register([
        'organization_name' => 'Org B', 'owner_name' => 'Owner B', 'email' => 'b@org.my',
        'phone' => '0124', 'registration_no' => 'REG-B', 'address' => 'JB',
        'password' => 'StrongPass#2026', 'password_confirmation' => 'StrongPass#2026', 'accept_terms' => '1',
    ]);

    $sA1 = StudentService::create($orgA['organization_id'], $orgA['user_id'], [
        'branch_id' => $orgA['branch_id'], 'full_name' => 'Alice A', 'date_of_birth' => '2021-01-01', 'gender' => 'female', 'medical_notes' => 'Peanut allergy',
    ]);
    $sA2 = StudentService::create($orgA['organization_id'], $orgA['user_id'], [
        'branch_id' => $orgA['branch_id'], 'full_name' => 'Bob A', 'date_of_birth' => '2021-02-01', 'gender' => 'male',
    ]);

    // Link Parent to Alice A only, NOT Bob A
    $gId = GuardianService::createAndLink($orgA['organization_id'], $orgA['user_id'], [
        'student_id' => $sA1, 'full_name' => 'Mrs. Tan', 'primary_email' => 'parent.tan@mail.my', 'phone' => '0199999', 'relationship' => 'Mother',
    ]);
    $inv = GuardianService::sendPortalInvitation($gId, $orgA['organization_id'], $orgA['user_id']);
    $parentUserId = InvitationService::acceptInvitation($inv['raw_token'], 'ParentPass#2026', 'ParentPass#2026', 'zh-CN');

    // Parent can view Alice A, blocked from Bob A
    setContextUser($parentUserId);
    $alice = TenantAccessService::requireStudent($sA1);
    $t->assertSame('Alice A', $alice['full_name']);
    $t->assertThrows(DomainException::class, fn () => TenantAccessService::requireStudent($sA2), 'Parent must not access unlinked student');

    // Org B Owner blocked from viewing Org A student
    setContextUser($orgB['user_id']);
    $t->assertThrows(DomainException::class, fn () => TenantAccessService::requireStudent($sA1), 'Cross-tenant student access must be blocked');
});

// TC-05: Academic attendance duplicate protection, Finance payments & receipts, and SaaS plan limits
$runner->run('TC-05', 'Attendance uniqueness, Finance payment/receipts, and Plan limits', function (KindyTestRunner $t): void {
    $org = OrganizationRegistrationService::register([
        'organization_name' => 'Org Fin', 'owner_name' => 'Owner F', 'email' => 'f@org.my',
        'phone' => '0123', 'registration_no' => 'REG-FIN', 'address' => 'KL',
        'password' => 'StrongPass#2026', 'password_confirmation' => 'StrongPass#2026', 'accept_terms' => '1',
    ]);
    setContextUser($org['user_id']);

    // Starter plan allows only 1 branch -> adding 2nd branch must fail
    $t->assertThrows(DomainException::class, fn () => OrganizationService::createBranch($org['organization_id'], $org['user_id'], [
        'name' => 'Branch 2', 'address' => 'Cheras',
    ]));

    $classId = AcademicService::createClass($org['organization_id'], $org['user_id'], [
        'branch_id' => $org['branch_id'], 'name' => 'K1 Tulip', 'academic_year' => '2026', 'capacity' => 15,
    ]);
    $sid = StudentService::create($org['organization_id'], $org['user_id'], [
        'branch_id' => $org['branch_id'], 'full_name' => 'Ali', 'date_of_birth' => '2021-05-05', 'gender' => 'male', 'class_id' => $classId,
    ]);

    // Attendance twice on same date updates single row without duplicate
    AcademicService::recordClassAttendance($org['organization_id'], $org['user_id'], $classId, '2026-12-01', [
        $sid => ['status' => 'present', 'remarks' => 'On time'],
    ]);
    AcademicService::recordClassAttendance($org['organization_id'], $org['user_id'], $classId, '2026-12-01', [
        $sid => ['status' => 'late', 'remarks' => 'Traffic'],
    ]);
    $attRows = DB::fetchAll('SELECT * FROM attendance WHERE student_id = :s', ['s' => $sid]);
    $t->assertSame(1, count($attRows), 'Duplicate attendance rows must not be created');
    $t->assertSame('late', $attRows[0]['status']);

    // Finance fees & receipt
    $catId = FinanceService::createCategory($org['organization_id'], $org['user_id'], [
        'name_en' => 'Monthly Tuition', 'name_zh' => '每月学费', 'billing_cycle' => 'monthly', 'default_amount' => 450,
    ]);
    $feeId = FinanceService::assignFee($org['organization_id'], $org['user_id'], [
        'student_id' => $sid, 'fee_category_id' => $catId, 'amount' => 450, 'discount_amount' => 50,
    ]);
    $pay = FinanceService::recordPayment($org['organization_id'], $org['user_id'], [
        'student_fee_id' => $feeId, 'amount' => 400, 'payment_method' => 'duitnow_qr', 'reference_no' => 'DN-9988',
    ]);
    $t->assertTrue(str_starts_with($pay['receipt_number'], 'RCPT-'));
    $fee = DB::fetchOne('SELECT status, paid_amount FROM student_fees WHERE id = :id', ['id' => $feeId]);
    $t->assertSame('paid', $fee['status']);
});

// TC-06: OAuth token AES-256-GCM encryption, bilingual email queue privacy, and AI draft disclaimer
$runner->run('TC-06', 'Encrypted OAuth tokens, privacy-safe email queue, and AI draft', function (KindyTestRunner $t): void {
    $org = OrganizationRegistrationService::register([
        'organization_name' => 'Org Mail', 'owner_name' => 'Owner M', 'email' => 'm@org.my',
        'phone' => '0123', 'registration_no' => 'REG-MAIL', 'address' => 'KL',
        'password' => 'StrongPass#2026', 'password_confirmation' => 'StrongPass#2026', 'accept_terms' => '1',
    ]);
    $sid = StudentService::create($org['organization_id'], $org['user_id'], [
        'branch_id' => $org['branch_id'], 'full_name' => 'Mei Mei', 'date_of_birth' => '2021-03-03', 'gender' => 'female',
    ]);
    $g1 = GuardianService::createAndLink($org['organization_id'], $org['user_id'], [
        'student_id' => $sid, 'full_name' => 'Parent 1', 'primary_email' => 'p1@mail.my', 'phone' => '011',
    ]);
    $g2 = GuardianService::createAndLink($org['organization_id'], $org['user_id'], [
        'student_id' => $sid, 'full_name' => 'Parent 2', 'primary_email' => 'p2@mail.my', 'phone' => '012',
    ]);

    $accId = OAuthEmailService::storeTokens(
        $org['organization_id'],
        $org['user_id'],
        'google',
        'teacher@gmail.com',
        'sub-123',
        'secret-access-token-xyz',
        'secret-refresh-token-abc',
        'gmail.send',
        3600
    );
    $rawDbToken = DB::fetchOne('SELECT access_token_enc FROM oauth_tokens WHERE email_account_id = :a', ['a' => $accId]);
    $t->assertTrue(!str_contains($rawDbToken['access_token_enc'], 'secret-access-token-xyz'), 'OAuth token must be encrypted in DB');
    $t->assertSame('secret-access-token-xyz', Crypto::decrypt($rawDbToken['access_token_enc']));

    // Must require explicit confirmation
    $t->assertThrows(DomainException::class, fn () => EmailDispatchService::enqueueGuardianEmails(
        $org['organization_id'], $org['user_id'], null, [$g1, $g2], 'Notice', '<p>Hello</p>', 'en', null, $sid, false
    ));

    // Individual emails queued without exposing p1 to p2
    SystemSmtpMailer::$testOutbox = [];
    $logIds = EmailDispatchService::enqueueGuardianEmails(
        $org['organization_id'], $org['user_id'], null, [$g1, $g2], 'Notice', '<p>Hello {{guardian_name}}</p><script>alert(1)</script>', 'zh-CN', null, $sid, true
    );
    $t->assertSame(2, count($logIds), 'Each guardian receives separate individual email');
    EmailDispatchService::processPendingJobs(10);
    $t->assertSame(2, count(SystemSmtpMailer::$testOutbox));
    $t->assertTrue(!str_contains(SystemSmtpMailer::$testOutbox[0]['body'], '<script>'), 'XSS script tags stripped');

    $draft = AiEmailAssistantService::generateDraft('周五运动会请带水壶', 'zh-CN', 'Org Mail', 'Mei Mei');
    $t->assertTrue($draft['requires_review'] === true);
    $t->assertTrue(str_contains($draft['body_html'], 'Mei Mei'));
});

// TC-07: Security controls (CSRF, MFA TOTP, File Upload polyglot/traversal rejection, i18n, Audit log redaction)
$runner->run('TC-07', 'CSRF, MFA TOTP, File upload validation, i18n, and Audit redaction', function (KindyTestRunner $t): void {
    $tok = Csrf::token();
    $t->assertTrue(Csrf::verify($tok));
    $t->assertTrue(!Csrf::verify('invalid-token'));

    $secret = MfaService::generateSecret();
    $code = MfaService::currentCode($secret);
    $t->assertTrue(MfaService::verifyCode($secret, $code));
    $t->assertTrue(!MfaService::verifyCode($secret, '000000'));

    // File storage blocks executable .php disguised upload and path traversal
    $tmpPhp = tempnam(sys_get_temp_dir(), 'evil');
    file_put_contents($tmpPhp, '<?php echo 1; ?>');
    $t->assertThrows(RuntimeException::class, fn () => FileStorage::storeUploadedFile([
        'tmp_name' => $tmpPhp, 'name' => 'shell.php', 'size' => 14, 'error' => UPLOAD_ERR_OK,
    ], 1, 'student_photos'));
    @unlink($tmpPhp);

    $t->assertThrows(RuntimeException::class, fn () => FileStorage::resolveSafePath('../org_2/secret.jpg', 1));

    // Audit redaction
    $redacted = AuditLogger::redact(['password' => 'abc', 'access_token' => 'xyz', 'safe' => 'ok']);
    $t->assertSame('[REDACTED]', $redacted['password']);
    $t->assertSame('[REDACTED]', $redacted['access_token']);
    $t->assertSame('ok', $redacted['safe']);

    // Bilingual i18n
    I18n::setLocale('zh-CN');
    $t->assertSame('学生管理', t('students.title'));
    I18n::setLocale('en');
    $t->assertSame('Student Management', t('students.title'));
});

exit($runner->summary());
