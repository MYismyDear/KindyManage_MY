<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\DB;
use App\Helpers\I18n;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Security\AuditLogger;
use App\Security\TenantContext;
use App\Services\AuthService;
use App\Services\InvitationService;
use App\Services\OrganizationRegistrationService;
use DomainException;

final class AuthController
{
    public function health(Request $request): Response
    {
        try {
            DB::fetchOne('SELECT 1 AS ok');
            return Response::json(['status' => 'healthy', 'timestamp' => utc_now()]);
        } catch (\Throwable) {
            return Response::json(['status' => 'unhealthy'], 503);
        }
    }

    public function home(Request $request): Response
    {
        if (!empty($_SESSION['user_id'])) {
            return Response::redirect('/dashboard');
        }
        return Response::redirect('/login');
    }

    public function switchLanguage(Request $request): Response
    {
        $lang = (string) $request->input('locale', 'en');
        if (I18n::isSupported($lang)) {
            $_SESSION['locale'] = $lang;
            if (!empty($_SESSION['user_id'])) {
                DB::execute('UPDATE users SET preferred_language = :l WHERE id = :id', [
                    'l' => $lang,
                    'id' => (int) $_SESSION['user_id'],
                ]);
            }
        }
        $referer = $request->header('referer') ?: '/';
        return Response::redirect($referer);
    }

    public function showLogin(Request $request): Response
    {
        if (!empty($_SESSION['user_id'])) {
            return Response::redirect('/dashboard');
        }
        return Response::html(View::render('auth/login', ['title' => t('auth.login_title')], 'layouts/auth'));
    }

    public function login(Request $request): Response
    {
        try {
            $email = (string) $request->input('email', '');
            $password = (string) $request->input('password', '');
            $mfaCode = $request->input('mfa_code');

            $result = AuthService::attemptLogin($email, $password, $request->ip(), $mfaCode !== null ? (string) $mfaCode : null);

            if ($result['status'] === 'mfa_required') {
                return Response::html(View::render('auth/login', [
                    'title' => t('auth.login_title'),
                    'mfa_required' => true,
                    'prefill_email' => $email,
                ], 'layouts/auth'));
            }

            $user = $result['user'];
            if ($user['account_status'] === 'pending_verification' && $user['email_verified_at'] === null) {
                return Response::redirect('/verify-notice');
            }
            return Response::redirect('/dashboard');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
            return Response::redirect('/login');
        }
    }

    public function logout(Request $request): Response
    {
        $orgId = TenantContext::isAuthenticated() ? TenantContext::organizationId() : null;
        $userId = TenantContext::isAuthenticated() ? TenantContext::userId() : ($_SESSION['user_id'] ?? null);
        AuthService::logout($orgId, $userId ? (int) $userId : null);
        return Response::redirect('/login');
    }

    public function showRegisterOrg(Request $request): Response
    {
        if (!empty($_SESSION['user_id'])) {
            return Response::redirect('/dashboard');
        }
        return Response::html(View::render('auth/register_org', ['title' => t('auth.register_org_title')], 'layouts/auth'));
    }

    public function registerOrg(Request $request): Response
    {
        try {
            $res = OrganizationRegistrationService::register($request->all(), $request->ip());
            // Sign in newly created Owner into pending-verification session so they see verify notice / onboarding
            $_SESSION['user_id'] = $res['user_id'];
            $_SESSION['session_version'] = 1;
            View::flash('success', t('org.registered_success'));
            return Response::redirect('/verify-notice');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
            return Response::redirect('/register');
        }
    }

    public function verifyNotice(Request $request): Response
    {
        return Response::html(View::render('auth/verify_notice', ['title' => 'Email Verification'], 'layouts/auth'));
    }

    public function resendVerification(Request $request): Response
    {
        if (empty($_SESSION['user_id'])) {
            return Response::redirect('/login');
        }
        AuthService::resendVerification((int) $_SESSION['user_id']);
        View::flash('success', t('auth.verify_sent'));
        return Response::redirect('/verify-notice');
    }

    public function verifyEmail(Request $request): Response
    {
        try {
            $token = (string) $request->query('token', '');
            AuthService::verifyEmailToken($token);
            View::flash('success', t('auth.verify_success'));
            if (!empty($_SESSION['user_id'])) {
                return Response::redirect('/onboarding');
            }
            return Response::redirect('/login');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
            return Response::redirect('/login');
        }
    }

    public function showForgotPassword(Request $request): Response
    {
        return Response::html(View::render('auth/forgot_password', ['title' => t('auth.forgot_password')], 'layouts/auth'));
    }

    public function sendPasswordReset(Request $request): Response
    {
        AuthService::requestPasswordReset((string) $request->input('email', ''), $request->ip());
        View::flash('info', t('auth.reset_generic'));
        return Response::redirect('/forgot-password');
    }

    public function showResetPassword(Request $request): Response
    {
        return Response::html(View::render('auth/reset_password', [
            'title' => t('auth.reset_password'),
            'token' => (string) $request->query('token', ''),
        ], 'layouts/auth'));
    }

    public function resetPassword(Request $request): Response
    {
        $token = (string) $request->input('token', '');
        try {
            AuthService::resetPassword(
                $token,
                (string) $request->input('password', ''),
                (string) $request->input('password_confirmation', '')
            );
            View::flash('success', t('auth.reset_success'));
            return Response::redirect('/login');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
            return Response::redirect('/reset-password?token=' . urlencode($token));
        }
    }

    public function showAcceptInvite(Request $request): Response
    {
        $token = (string) $request->query('token', '');
        try {
            $inv = InvitationService::findValidInvitation($token);
            return Response::html(View::render('auth/accept_invite', [
                'title' => 'Accept Invitation',
                'invitation' => $inv,
                'token' => $token,
            ], 'layouts/auth'));
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
            return Response::redirect('/login');
        }
    }

    public function acceptInvite(Request $request): Response
    {
        $token = (string) $request->input('token', '');
        try {
            InvitationService::acceptInvitation(
                $token,
                (string) $request->input('password', ''),
                (string) $request->input('password_confirmation', ''),
                (string) $request->input('preferred_language', 'en')
            );
            View::flash('success', 'Account activated! Please sign in with your email and password.');
            return Response::redirect('/login');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
            return Response::redirect('/invite/accept?token=' . urlencode($token));
        }
    }
}
