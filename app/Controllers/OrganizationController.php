<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\DB;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Security\AuditLogger;
use App\Security\TenantContext;
use App\Services\AccountManagementService;
use App\Services\InvitationService;
use App\Services\OrganizationService;
use App\Services\SubscriptionService;
use DomainException;

final class OrganizationController
{
    public function settings(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $org = OrganizationService::getDetails($orgId);
        return Response::html(View::render('admin/organization', [
            'title' => t('nav.organization'),
            'org' => $org,
        ]));
    }

    public function updateSettings(Request $request): Response
    {
        try {
            OrganizationService::updateProfile(
                TenantContext::requireOrganizationId(),
                TenantContext::userId(),
                $request->all(),
                $request->file('logo')
            );
            View::flash('success', 'Organization settings updated.');
        } catch (DomainException|\RuntimeException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/organization');
    }

    public function branches(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        return Response::html(View::render('admin/branches', [
            'title' => t('nav.branches'),
            'branches' => OrganizationService::listBranches($orgId),
        ]));
    }

    public function createBranch(Request $request): Response
    {
        try {
            OrganizationService::createBranch(TenantContext::requireOrganizationId(), TenantContext::userId(), $request->all());
            View::flash('success', 'Branch created successfully.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/branches');
    }

    public function staff(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $users = DB::fetchAll(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name, b.name AS branch_name
             FROM users u
             INNER JOIN user_roles ur ON ur.user_id = u.id
             INNER JOIN roles r ON r.id = ur.role_id
             LEFT JOIN branches b ON b.id = u.branch_id
             WHERE u.organization_id = :oid AND r.slug != "parent"
             ORDER BY u.created_at DESC',
            ['oid' => $orgId]
        );
        $invitations = DB::fetchAll(
            'SELECT i.*, r.name AS role_name FROM invitations i
             INNER JOIN roles r ON r.id = i.role_id
             WHERE i.organization_id = :oid ORDER BY i.created_at DESC LIMIT 30',
            ['oid' => $orgId]
        );
        $branches = OrganizationService::listBranches($orgId);
        $classes = DB::fetchAll('SELECT id, name FROM classes WHERE organization_id = :o ORDER BY name ASC', ['o' => $orgId]);

        return Response::html(View::render('admin/staff', [
            'title' => t('nav.staff'),
            'users' => $users,
            'invitations' => $invitations,
            'branches' => $branches,
            'classes' => $classes,
        ]));
    }

    public function inviteStaff(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        try {
            $classIds = array_map('intval', (array) ($request->input('class_ids', []) ?? []));
            $branchId = $request->input('branch_id') ? (int) $request->input('branch_id') : null;
            $method = (string) $request->input('method', 'invite');

            InvitationService::createInvitation(
                $orgId,
                TenantContext::userId(),
                (string) $request->input('role_slug', 'teacher'),
                (string) $request->input('full_name', ''),
                (string) $request->input('email', ''),
                $branchId,
                ['class_ids' => $classIds],
                $method === 'admin_created'
            );
            View::flash('success', 'Staff invitation sent securely.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/staff');
    }

    public function revokeInvitation(Request $request): Response
    {
        try {
            InvitationService::revokeInvitation(
                (int) $request->param('id'),
                TenantContext::requireOrganizationId(),
                TenantContext::userId()
            );
            View::flash('info', 'Invitation revoked.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/staff');
    }

    public function updateAccountStatus(Request $request): Response
    {
        try {
            AccountManagementService::changeStatus(
                (int) $request->param('id'),
                TenantContext::requireOrganizationId(),
                TenantContext::userId(),
                (string) $request->input('status', '')
            );
            View::flash('success', 'Account status updated.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/staff');
    }

    public function updateAccountRole(Request $request): Response
    {
        try {
            $branchId = $request->input('branch_id') ? (int) $request->input('branch_id') : null;
            AccountManagementService::changeRoleAndBranch(
                (int) $request->param('id'),
                TenantContext::requireOrganizationId(),
                TenantContext::userId(),
                (string) $request->input('role_slug', ''),
                $branchId
            );
            View::flash('success', 'Role and branch updated.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/staff');
    }

    public function revokeSessions(Request $request): Response
    {
        try {
            AccountManagementService::revokeSessions(
                (int) $request->param('id'),
                TenantContext::requireOrganizationId(),
                TenantContext::userId()
            );
            View::flash('info', 'All active sessions for user revoked.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/staff');
    }

    public function subscription(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        return Response::html(View::render('admin/subscription', [
            'title' => t('subscription.title'),
            'subscription' => SubscriptionService::currentForOrg($orgId),
            'plans' => SubscriptionService::allPlans(),
        ]));
    }

    public function changeSubscription(Request $request): Response
    {
        try {
            SubscriptionService::changePlan(
                TenantContext::requireOrganizationId(),
                TenantContext::userId(),
                (string) $request->input('plan_slug', ''),
                (string) $request->input('billing_cycle', 'monthly')
            );
            View::flash('success', 'Subscription plan updated.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/subscription');
    }

    public function auditLogs(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $logs = DB::fetchAll(
            'SELECT a.*, u.email AS actor_email
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.actor_user_id
             WHERE a.organization_id = :oid
             ORDER BY a.id DESC LIMIT 100',
            ['oid' => $orgId]
        );
        return Response::html(View::render('admin/audit_logs', [
            'title' => t('nav.audit_logs'),
            'logs' => $logs,
        ]));
    }

    public function superAdminPanel(Request $request): Response
    {
        $orgs = DB::fetchAll(
            'SELECT o.*, sp.name_en AS plan_name, s.status AS sub_status,
                    (SELECT COUNT(*) FROM students st WHERE st.organization_id = o.id AND st.status != "archived") AS student_count
             FROM organizations o
             LEFT JOIN subscriptions s ON s.organization_id = o.id
             LEFT JOIN subscription_plans sp ON sp.id = s.plan_id
             ORDER BY o.created_at DESC'
        );
        $plans = SubscriptionService::allPlans();
        $secLogs = DB::fetchAll(
            'SELECT a.*, u.email AS actor_email FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_user_id ORDER BY a.id DESC LIMIT 50'
        );

        return Response::html(View::render('admin/super_admin', [
            'title' => t('nav.super_admin'),
            'orgs' => $orgs,
            'plans' => $plans,
            'secLogs' => $secLogs,
        ]));
    }

    public function toggleOrganizationStatus(Request $request): Response
    {
        $orgId = (int) $request->param('id');
        $status = (string) $request->input('status', 'active');
        if (!in_array($status, ['active', 'suspended'], true)) {
            View::flash('danger', 'Invalid status.');
            return Response::redirect('/platform');
        }
        DB::execute('UPDATE organizations SET status = :st, updated_at = :ua WHERE id = :id', [
            'st' => $status,
            'ua' => utc_now(),
            'id' => $orgId,
        ]);
        AuditLogger::log('platform.org_status_changed', $orgId, TenantContext::userId(), 'organization', $orgId, ['status' => $status]);
        View::flash('success', 'Organization status updated.');
        return Response::redirect('/platform');
    }
}
