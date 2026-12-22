<div class="card km-card p-4 mb-4">
    <h2 class="h6 fw-semibold mb-3">Registered Kindergarten Organizations</h2>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Organization</th><th>Reg No</th><th>Plan</th><th>Students</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($orgs as $org): ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($org['name']) ?></div>
                        <div class="small text-muted"><?= e($org['email']) ?></div>
                    </td>
                    <td class="small"><?= e($org['registration_no']) ?></td>
                    <td class="small"><?= e($org['plan_name'] ?? '-') ?> (<?= e($org['sub_status'] ?? '-') ?>)</td>
                    <td><?= (int) $org['student_count'] ?></td>
                    <td><span class="badge bg-<?= $org['status'] === 'active' ? 'success' : 'danger' ?>"><?= e($org['status']) ?></span></td>
                    <td>
                        <form method="post" action="/platform/organizations/<?= (int) $org['id'] ?>/status">
                            <?= csrf_field() ?>
                            <input type="hidden" name="status" value="<?= $org['status'] === 'active' ? 'suspended' : 'active' ?>">
                            <button type="submit" class="btn btn-sm btn-outline-<?= $org['status'] === 'active' ? 'danger' : 'success' ?>">
                                <?= $org['status'] === 'active' ? 'Suspend' : 'Activate' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card km-card p-4">
    <h2 class="h6 fw-semibold mb-3">Platform Security Audit Logs</h2>
    <div class="table-responsive">
        <table class="table table-sm">
            <thead><tr><th>Time</th><th>Org ID</th><th>Actor</th><th>Action</th><th>IP</th></tr></thead>
            <tbody>
            <?php foreach ($secLogs as $log): ?>
                <tr>
                    <td class="small"><?= e(format_date_my((string) $log['created_at'])) ?></td>
                    <td><?= e((string) ($log['organization_id'] ?? '-')) ?></td>
                    <td class="small"><?= e($log['actor_email'] ?? 'CLI/System') ?></td>
                    <td><code><?= e($log['action']) ?></code></td>
                    <td class="small"><?= e($log['ip_address']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
