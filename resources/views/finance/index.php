<?php

declare(strict_types=1);

use App\Security\TenantContext;
?>
<?php if (TenantContext::hasPermission('finance.manage')): ?>
<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="card km-card p-4 h-100">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('finance.categories')) ?></h2>
            <form method="post" action="/finance/categories">
                <?= csrf_field() ?>
                <div class="mb-2"><input type="text" name="name_en" class="form-control form-control-sm" placeholder="Name (EN)" required></div>
                <div class="mb-2"><input type="text" name="name_zh" class="form-control form-control-sm" placeholder="名称 (中文)" required></div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <select name="billing_cycle" class="form-select form-select-sm">
                            <option value="monthly">Monthly</option>
                            <option value="one_time">One-Time</option>
                            <option value="term">Term</option>
                        </select>
                    </div>
                    <div class="col-6"><input type="number" step="0.01" name="default_amount" class="form-control form-control-sm" placeholder="MYR" required></div>
                </div>
                <button type="submit" class="btn btn-sm btn-primary w-100"><?= e(t('common.create')) ?></button>
            </form>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card km-card p-4 h-100">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('finance.assign_fee')) ?></h2>
            <form method="post" action="/finance/fees">
                <?= csrf_field() ?>
                <div class="mb-2">
                    <select name="student_id" class="form-select form-select-sm" required>
                        <?php foreach ($students as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['full_name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <select name="fee_category_id" class="form-select form-select-sm" required>
                        <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name_en']) ?> (<?= e(format_myr($c['default_amount'])) ?>)</option><?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><input type="month" name="billing_month" class="form-control form-control-sm" value="<?= e(gmdate('Y-m')) ?>" required></div>
                    <div class="col-6"><input type="date" name="due_date" class="form-control form-control-sm" value="<?= e(gmdate('Y-m-d', time() + 14 * 86400)) ?>" required></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><input type="number" step="0.01" name="amount" class="form-control form-control-sm" placeholder="Amount MYR" required></div>
                    <div class="col-6"><input type="number" step="0.01" name="discount_amount" class="form-control form-control-sm" value="0.00" placeholder="Discount"></div>
                </div>
                <button type="submit" class="btn btn-sm btn-success w-100"><?= e(t('finance.assign_fee')) ?></button>
            </form>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card km-card p-4 h-100">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('finance.record_payment')) ?></h2>
            <form method="post" action="/finance/payments">
                <?= csrf_field() ?>
                <div class="mb-2">
                    <select name="student_fee_id" class="form-select form-select-sm" required>
                        <?php foreach ($fees as $f): ?>
                            <?php $bal = max(0, (float) $f['amount'] - (float) $f['discount_amount'] - (float) $f['paid_amount']); ?>
                            <?php if ($bal > 0 && $f['status'] !== 'cancelled'): ?>
                                <option value="<?= (int) $f['id'] ?>"><?= e($f['student_name']) ?> — <?= e($f['title']) ?> (Bal: <?= e(format_myr($bal)) ?>)</option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><input type="number" step="0.01" name="amount" class="form-control form-control-sm" placeholder="Paid MYR" required></div>
                    <div class="col-6">
                        <select name="payment_method" class="form-select form-select-sm">
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="duitnow_qr">DuitNow QR</option>
                            <option value="cash">Cash</option>
                            <option value="fpx_manual">FPX Ref</option>
                            <option value="cheque">Cheque</option>
                        </select>
                    </div>
                </div>
                <div class="mb-2"><input type="text" name="reference_no" class="form-control form-control-sm" placeholder="Reference No (No card numbers)"></div>
                <button type="submit" class="btn btn-sm btn-warning w-100"><?= e(t('finance.record_payment')) ?></button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card km-card p-4 mb-4">
    <h2 class="h6 fw-semibold mb-3">Student Fee Statements</h2>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Student</th><th>Title</th><th>Month</th><th>Net (MYR)</th><th>Paid</th><th>Balance</th><th>Due</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($fees as $f): ?>
                <?php $net = (float) $f['amount'] - (float) $f['discount_amount']; $bal = max(0, $net - (float) $f['paid_amount']); ?>
                <tr>
                    <td class="fw-semibold"><?= e($f['student_name']) ?></td>
                    <td><?= e($f['title']) ?></td>
                    <td><?= e($f['billing_month']) ?></td>
                    <td><?= e(format_myr($net)) ?></td>
                    <td><?= e(format_myr($f['paid_amount'])) ?></td>
                    <td class="fw-bold"><?= e(format_myr($bal)) ?></td>
                    <td class="small"><?= e($f['due_date']) ?></td>
                    <td><span class="badge bg-<?= $f['status'] === 'paid' ? 'success' : ($f['status'] === 'overdue' ? 'danger' : 'warning text-dark') ?>"><?= e(t('finance.status.' . $f['status'])) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card km-card p-4">
    <h2 class="h6 fw-semibold mb-3">Official Payment Receipts</h2>
    <div class="table-responsive">
        <table class="table table-sm">
            <thead><tr><th>Receipt #</th><th>Student</th><th>Fee</th><th>Method</th><th>Amount</th><th>Issued (MYT)</th></tr></thead>
            <tbody>
            <?php foreach ($receipts as $r): ?>
                <tr>
                    <td class="font-monospace small fw-bold"><?= e($r['receipt_number']) ?></td>
                    <td><?= e($r['student_name']) ?></td>
                    <td><?= e($r['title']) ?></td>
                    <td><?= e($r['payment_method']) ?> (<?= e($r['reference_no'] ?? '-') ?>)</td>
                    <td><?= e(format_myr($r['amount'])) ?></td>
                    <td class="small"><?= e(format_date_my((string) $r['issued_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
