<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Security\AuditLogger;
use DomainException;

final class SubscriptionService
{
    /** @return array<string, mixed> */
    public static function currentForOrg(int $organizationId): array
    {
        $sub = DB::fetchOne(
            'SELECT s.*, sp.slug AS plan_slug, sp.name_en, sp.name_zh, sp.monthly_price_myr, sp.annual_price_myr, sp.max_students, sp.max_branches
             FROM subscriptions s
             INNER JOIN subscription_plans sp ON sp.id = s.plan_id
             WHERE s.organization_id = :oid
             ORDER BY s.id DESC LIMIT 1',
            ['oid' => $organizationId]
        );

        if ($sub === null) {
            throw new DomainException('No active subscription found for organization.');
        }

        $studentCountRow = DB::fetchOne(
            "SELECT COUNT(*) AS cnt FROM students WHERE organization_id = :oid AND status != 'archived'",
            ['oid' => $organizationId]
        );
        $branchCountRow = DB::fetchOne(
            "SELECT COUNT(*) AS cnt FROM branches WHERE organization_id = :oid AND status = 'active'",
            ['oid' => $organizationId]
        );

        $sub['used_students'] = (int) ($studentCountRow['cnt'] ?? 0);
        $sub['used_branches'] = (int) ($branchCountRow['cnt'] ?? 0);
        return $sub;
    }

    public static function assertCanAddStudent(int $organizationId): void
    {
        $sub = self::currentForOrg($organizationId);
        if (!in_array($sub['status'], ['trialing', 'active'], true)) {
            throw new DomainException('Subscription is not active.');
        }
        if ((int) $sub['used_students'] >= (int) $sub['max_students']) {
            throw new DomainException(t('error.plan_limit_students', ['limit' => (string) $sub['max_students']]));
        }
    }

    public static function assertCanAddBranch(int $organizationId): void
    {
        $sub = self::currentForOrg($organizationId);
        if (!in_array($sub['status'], ['trialing', 'active'], true)) {
            throw new DomainException('Subscription is not active.');
        }
        if ((int) $sub['used_branches'] >= (int) $sub['max_branches']) {
            throw new DomainException(t('error.plan_limit_branches', ['limit' => (string) $sub['max_branches']]));
        }
    }

    public static function changePlan(int $organizationId, int $actorUserId, string $planSlug, string $billingCycle = 'monthly'): void
    {
        if (!in_array($billingCycle, ['monthly', 'annual'], true)) {
            throw new DomainException('Invalid billing cycle.');
        }

        $plan = DB::fetchOne('SELECT * FROM subscription_plans WHERE slug = :s AND is_active = 1', ['s' => $planSlug]);
        if ($plan === null) {
            throw new DomainException('Selected plan not found.');
        }

        $current = self::currentForOrg($organizationId);
        if ((int) $current['used_students'] > (int) $plan['max_students']) {
            throw new DomainException('Current active student count exceeds the selected plan limit. Archive inactive students first.');
        }
        if ((int) $current['used_branches'] > (int) $plan['max_branches']) {
            throw new DomainException('Current active branch count exceeds the selected plan limit.');
        }

        $now = utc_now();
        $periodDays = $billingCycle === 'annual' ? 365 : 30;
        $periodEnd = gmdate('Y-m-d H:i:s', time() + ($periodDays * 86400));

        DB::execute(
            "UPDATE subscriptions
             SET plan_id = :pid, billing_cycle = :cycle, status = 'active', payment_status = 'paid',
                 current_period_start = :start, current_period_end = :end, cancelled_at = NULL, updated_at = :ua
             WHERE id = :id AND organization_id = :oid",
            [
                'pid' => (int) $plan['id'],
                'cycle' => $billingCycle,
                'start' => $now,
                'end' => $periodEnd,
                'ua' => $now,
                'id' => (int) $current['id'],
                'oid' => $organizationId,
            ]
        );

        AuditLogger::log('subscription.plan_changed', $organizationId, $actorUserId, 'subscription', (int) $current['id'], [
            'plan' => $planSlug,
            'cycle' => $billingCycle,
        ]);
    }

    public static function cancel(int $organizationId, int $actorUserId): void
    {
        $current = self::currentForOrg($organizationId);
        $now = utc_now();
        DB::execute(
            "UPDATE subscriptions SET status = 'cancelled', cancelled_at = :ts, updated_at = :ua WHERE id = :id AND organization_id = :oid",
            ['ts' => $now, 'ua' => $now, 'id' => (int) $current['id'], 'oid' => $organizationId]
        );
        AuditLogger::log('subscription.cancelled', $organizationId, $actorUserId, 'subscription', (int) $current['id']);
    }

    /** @return list<array<string, mixed>> */
    public static function allPlans(): array
    {
        return DB::fetchAll('SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY monthly_price_myr ASC');
    }
}
