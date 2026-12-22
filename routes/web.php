<?php

declare(strict_types=1);

use App\Controllers\AcademicController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\EmailController;
use App\Controllers\FinanceController;
use App\Controllers\OrganizationController;
use App\Http\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RbacMiddleware;
use App\Middleware\SecurityHeadersMiddleware;

$router = new Router();

$router->use(new SecurityHeadersMiddleware());
$router->use(new CsrfMiddleware());

$auth = new AuthMiddleware(true);
$authUnverified = new AuthMiddleware(false);

// Public & Auth Routes
$router->get('/health', [AuthController::class, 'health']);
$router->get('/', [AuthController::class, 'home']);
$router->post('/lang', [AuthController::class, 'switchLanguage']);

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);

$router->get('/register', [AuthController::class, 'showRegisterOrg']);
$router->post('/register', [AuthController::class, 'registerOrg']);

$router->get('/verify-notice', [AuthController::class, 'verifyNotice'], [$authUnverified]);
$router->post('/verify-resend', [AuthController::class, 'resendVerification'], [$authUnverified]);
$router->get('/verify-email', [AuthController::class, 'verifyEmail']);

$router->get('/forgot-password', [AuthController::class, 'showForgotPassword']);
$router->post('/forgot-password', [AuthController::class, 'sendPasswordReset']);
$router->get('/reset-password', [AuthController::class, 'showResetPassword']);
$router->post('/reset-password', [AuthController::class, 'resetPassword']);

$router->get('/invite/accept', [AuthController::class, 'showAcceptInvite']);
$router->post('/invite/accept', [AuthController::class, 'acceptInvite']);

// Authenticated Core Routes
$router->get('/dashboard', [DashboardController::class, 'index'], [$auth]);
$router->get('/onboarding', [DashboardController::class, 'onboarding'], [$auth, new RbacMiddleware('org.manage')]);
$router->post('/onboarding/complete', [DashboardController::class, 'completeOnboarding'], [$auth, new RbacMiddleware('org.manage')]);
$router->get('/profile', [DashboardController::class, 'profile'], [$auth]);
$router->post('/profile', [DashboardController::class, 'updateProfile'], [$auth]);
$router->post('/profile/mfa/setup', [DashboardController::class, 'setupMfa'], [$auth]);
$router->post('/profile/mfa/verify', [DashboardController::class, 'verifyMfa'], [$auth]);
$router->post('/profile/mfa/disable', [DashboardController::class, 'disableMfa'], [$auth]);
$router->get('/profile/pdpa-export', [DashboardController::class, 'exportMyData'], [$auth]);
$router->get('/files', [DashboardController::class, 'servePrivateFile'], [$auth]);

// Organization, Branches, Staff, Subscription, Audit, Platform Super Admin
$router->get('/organization', [OrganizationController::class, 'settings'], [$auth, new RbacMiddleware('org.manage')]);
$router->post('/organization', [OrganizationController::class, 'updateSettings'], [$auth, new RbacMiddleware('org.manage')]);
$router->get('/branches', [OrganizationController::class, 'branches'], [$auth, new RbacMiddleware('branches.manage')]);
$router->post('/branches', [OrganizationController::class, 'createBranch'], [$auth, new RbacMiddleware('branches.manage')]);

$router->get('/staff', [OrganizationController::class, 'staff'], [$auth, new RbacMiddleware('staff.manage')]);
$router->post('/staff/invite', [OrganizationController::class, 'inviteStaff'], [$auth, new RbacMiddleware('staff.manage')]);
$router->post('/staff/invitations/{id}/revoke', [OrganizationController::class, 'revokeInvitation'], [$auth, new RbacMiddleware('staff.manage')]);
$router->post('/staff/{id}/status', [OrganizationController::class, 'updateAccountStatus'], [$auth, new RbacMiddleware('staff.manage')]);
$router->post('/staff/{id}/role', [OrganizationController::class, 'updateAccountRole'], [$auth, new RbacMiddleware('staff.manage')]);
$router->post('/staff/{id}/revoke-sessions', [OrganizationController::class, 'revokeSessions'], [$auth, new RbacMiddleware('staff.manage')]);

$router->get('/subscription', [OrganizationController::class, 'subscription'], [$auth, new RbacMiddleware('subscription.manage')]);
$router->post('/subscription', [OrganizationController::class, 'changeSubscription'], [$auth, new RbacMiddleware('subscription.manage')]);
$router->get('/audit-logs', [OrganizationController::class, 'auditLogs'], [$auth, new RbacMiddleware('audit.view')]);

$router->get('/platform', [OrganizationController::class, 'superAdminPanel'], [$auth, new RbacMiddleware('platform.manage', ['super_admin'])]);
$router->post('/platform/organizations/{id}/status', [OrganizationController::class, 'toggleOrganizationStatus'], [$auth, new RbacMiddleware('platform.manage', ['super_admin'])]);

// Kindergarten Academic Modules
$router->get('/students', [AcademicController::class, 'students'], [$auth, new RbacMiddleware('students.view')]);
$router->post('/students', [AcademicController::class, 'createStudent'], [$auth, new RbacMiddleware('students.manage')]);
$router->get('/students/{id}', [AcademicController::class, 'viewStudent'], [$auth, new RbacMiddleware('students.view')]);
$router->post('/students/{id}', [AcademicController::class, 'updateStudent'], [$auth, new RbacMiddleware('students.manage')]);

$router->get('/guardians', [AcademicController::class, 'guardians'], [$auth, new RbacMiddleware('guardians.manage')]);
$router->post('/guardians', [AcademicController::class, 'createGuardian'], [$auth, new RbacMiddleware('guardians.manage')]);
$router->post('/guardians/{id}/invite', [AcademicController::class, 'inviteGuardian'], [$auth, new RbacMiddleware('guardians.manage')]);

$router->get('/classes', [AcademicController::class, 'classes'], [$auth, new RbacMiddleware('classes.view_assigned')]);
$router->post('/classes', [AcademicController::class, 'createClass'], [$auth, new RbacMiddleware('classes.manage')]);
$router->post('/classes/assign-teacher', [AcademicController::class, 'assignTeacher'], [$auth, new RbacMiddleware('classes.manage')]);
$router->post('/classes/assign-student', [AcademicController::class, 'assignStudent'], [$auth, new RbacMiddleware('classes.manage')]);

$router->get('/attendance', [AcademicController::class, 'attendance'], [$auth, new RbacMiddleware('attendance.view')]);
$router->post('/attendance', [AcademicController::class, 'saveAttendance'], [$auth, new RbacMiddleware('attendance.record')]);

$router->get('/daily-reports', [AcademicController::class, 'dailyReports'], [$auth, new RbacMiddleware('reports.view')]);
$router->post('/daily-reports', [AcademicController::class, 'saveDailyReport'], [$auth, new RbacMiddleware('reports.create')]);

$router->get('/announcements', [AcademicController::class, 'announcements'], [$auth, new RbacMiddleware('announcements.view')]);
$router->post('/announcements', [AcademicController::class, 'createAnnouncement'], [$auth, new RbacMiddleware('announcements.manage')]);
$router->post('/events', [AcademicController::class, 'createEvent'], [$auth, new RbacMiddleware('announcements.manage')]);

// Finance
$router->get('/finance', [FinanceController::class, 'index'], [$auth, new RbacMiddleware('finance.view')]);
$router->post('/finance/categories', [FinanceController::class, 'createCategory'], [$auth, new RbacMiddleware('finance.manage')]);
$router->post('/finance/fees', [FinanceController::class, 'assignFee'], [$auth, new RbacMiddleware('finance.manage')]);
$router->post('/finance/payments', [FinanceController::class, 'recordPayment'], [$auth, new RbacMiddleware('finance.manage')]);

// Email & OAuth 2.0
$router->get('/emails', [EmailController::class, 'index'], [$auth, new RbacMiddleware('email.send')]);
$router->get('/oauth/{provider}/connect', [EmailController::class, 'connectOAuth'], [$auth, new RbacMiddleware('email.connect')]);
$router->get('/oauth/{provider}/callback', [EmailController::class, 'callbackOAuth'], [$auth, new RbacMiddleware('email.connect')]);
$router->post('/oauth/accounts/{id}/disconnect', [EmailController::class, 'disconnectOAuth'], [$auth, new RbacMiddleware('email.connect')]);
$router->post('/emails/send', [EmailController::class, 'send'], [$auth, new RbacMiddleware('email.send')]);
$router->post('/api/v1/emails/ai-draft', [EmailController::class, 'aiDraft'], [$auth, new RbacMiddleware('email.send')]);

return $router;
