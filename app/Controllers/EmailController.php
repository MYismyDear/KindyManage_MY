<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\DB;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Integrations\OAuthEmailService;
use App\Security\TenantContext;
use App\Services\AiEmailAssistantService;
use App\Services\EmailDispatchService;
use App\Services\OrganizationService;
use App\Services\TenantAccessService;
use DomainException;

final class EmailController
{
    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = TenantContext::userId();

        // Never select or pass oauth_tokens to views/JS
        $accounts = DB::fetchAll(
            'SELECT id, provider, account_email, status, connected_at, updated_at
             FROM email_accounts WHERE organization_id = :o AND user_id = :u',
            ['o' => $orgId, 'u' => $userId]
        );

        $authorizedStudents = TenantAccessService::authorizedStudentsForCurrentUser();
        $sIds = array_column($authorizedStudents, 'id');
        $guardians = [];
        if (!empty($sIds)) {
            $ph = implode(',', array_fill(0, count($sIds), '?'));
            $guardians = DB::fetchAll(
                "SELECT DISTINCT g.id, g.full_name, g.primary_email, g.preferred_language, s.id AS student_id, s.full_name AS student_name
                 FROM guardians g
                 INNER JOIN student_guardians sg ON sg.guardian_id = g.id
                 INNER JOIN students s ON s.id = sg.student_id
                 WHERE g.organization_id = ? AND s.id IN ({$ph})
                 ORDER BY g.full_name ASC",
                array_merge([$orgId], $sIds)
            );
        }

        $templates = DB::fetchAll(
            'SELECT template_key, language, name, subject, body_html FROM email_templates
             WHERE organization_id IS NULL OR organization_id = :o ORDER BY id ASC',
            ['o' => $orgId]
        );

        $logs = DB::fetchAll(
            'SELECT el.*, u.full_name AS sender_name FROM email_logs el
             INNER JOIN users u ON u.id = el.sender_user_id
             WHERE el.organization_id = :o ORDER BY el.id DESC LIMIT 40',
            ['o' => $orgId]
        );

        return Response::html(View::render('emails/index', [
            'title' => t('email.title'),
            'accounts' => $accounts,
            'guardians' => $guardians,
            'templates' => $templates,
            'logs' => $logs,
        ]));
    }

    public function connectOAuth(Request $request): Response
    {
        $provider = (string) $request->param('provider', '');
        try {
            $url = OAuthEmailService::buildAuthorizationUrl($provider, TenantContext::userId(), TenantContext::requireOrganizationId());
            return Response::redirect($url);
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
            return Response::redirect('/emails');
        }
    }

    public function callbackOAuth(Request $request): Response
    {
        $provider = (string) $request->param('provider', '');
        $code = (string) $request->query('code', '');
        $state = (string) $request->query('state', '');
        $error = (string) $request->query('error', '');

        if ($error !== '') {
            View::flash('danger', 'OAuth authorization cancelled or failed: ' . $error);
            return Response::redirect('/emails');
        }

        try {
            OAuthEmailService::handleCallback($provider, $code, $state, TenantContext::userId(), TenantContext::requireOrganizationId());
            View::flash('success', ucfirst($provider) . ' account connected securely.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/emails');
    }

    public function disconnectOAuth(Request $request): Response
    {
        try {
            OAuthEmailService::disconnect((int) $request->param('id'), TenantContext::userId(), TenantContext::requireOrganizationId());
            View::flash('info', 'Email account disconnected and tokens removed.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/emails');
    }

    public function send(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $guardianIds = array_map('intval', (array) ($request->input('guardian_ids', []) ?? []));
        $emailAccountId = $request->input('email_account_id') ? (int) $request->input('email_account_id') : null;
        $confirmed = !empty($request->input('confirm_send'));

        try {
            $ids = EmailDispatchService::enqueueGuardianEmails(
                $orgId,
                TenantContext::userId(),
                $emailAccountId,
                $guardianIds,
                (string) $request->input('subject', ''),
                (string) $request->input('body_html', ''),
                (string) $request->input('language', 'en'),
                $request->input('template_key') ? (string) $request->input('template_key') : null,
                $request->input('student_id') ? (int) $request->input('student_id') : null,
                $confirmed
            );
            View::flash('success', count($ids) . ' individual privacy-protected email(s) queued for delivery.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }

        return Response::redirect('/emails');
    }

    public function aiDraft(Request $request): Response
    {
        $org = OrganizationService::getDetails(TenantContext::requireOrganizationId());
        $draft = AiEmailAssistantService::generateDraft(
            (string) $request->input('instruction', ''),
            (string) $request->input('language', 'en'),
            (string) $org['name'],
            (string) $request->input('student_name', ''),
            (string) $request->input('guardian_name', '')
        );
        return Response::json($draft);
    }
}
