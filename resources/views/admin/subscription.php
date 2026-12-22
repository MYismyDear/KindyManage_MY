<div class="alert alert-info small">
    <i class="bi bi-info-circle me-1"></i><?= e(t('subscription.disclaimer')) ?>
</div>

<div class="card km-card p-4 mb-4">
    <h2 class="h6 fw-semibold mb-3">Current Plan &amp; Usage</h2>
    <div class="row g-3">
        <div class="col-md-4">
            <div class="text-muted small">Plan</div>
            <div class="fs-5 fw-bold"><?= e($subscription['name_en']) ?> / <?= e($subscription['name_zh']) ?></div>
            <span class="badge bg-primary"><?= e($subscription['status']) ?> (<?= e($subscription['billing_cycle']) ?>)</span>
        </div>
        <div class="col-md-4">
            <div class="text-muted small">Students Used</div>
            <div class="fs-5 fw-bold"><?= (int) $subscription['used_students'] ?> / <?= (int) $subscription['max_students'] ?></div>
        </div>
        <div class="col-md-4">
            <div class="text-muted small">Branches Used</div>
            <div class="fs-5 fw-bold"><?= (int) $subscription['used_branches'] ?> / <?= (int) $subscription['max_branches'] ?></div>
        </div>
    </div>
</div>

<div class="row g-3">
    <?php foreach ($plans as $plan): ?>
        <div class="col-md-4">
            <div class="card km-card p-4 h-100">
                <h3 class="h5 fw-bold"><?= e($plan['name_en']) ?></h3>
                <div class="text-muted small mb-2"><?= e($plan['name_zh']) ?></div>
                <div class="fs-4 fw-bold text-primary mb-2"><?= e(format_myr($plan['monthly_price_myr'])) ?> <span class="fs-6 text-muted">/mo</span></div>
                <ul class="small text-muted mb-3">
                    <li>Up to <?= (int) $plan['max_students'] ?> active students</li>
                    <li>Up to <?= (int) $plan['max_branches'] ?> branch(es)</li>
                    <li>Annual: <?= e(format_myr($plan['annual_price_myr'])) ?>/yr</li>
                </ul>
                <form method="post" action="/subscription" class="mt-auto">
                    <?= csrf_field() ?>
                    <input type="hidden" name="plan_slug" value="<?= e($plan['slug']) ?>">
                    <select name="billing_cycle" class="form-select form-select-sm mb-2">
                        <option value="monthly">Monthly</option>
                        <option value="annual">Annual</option>
                    </select>
                    <button type="submit" class="btn btn-outline-primary w-100">Select <?= e($plan['name_en']) ?></button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>
