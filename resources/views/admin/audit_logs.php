<div class="card km-card p-4">
    <h2 class="h6 fw-semibold mb-3"><?= e(t('nav.audit_logs')) ?></h2>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Time (MYT)</th><th>Actor</th><th>Action</th><th>Entity</th><th>IP</th><th>Metadata</th></tr></thead>
            <tbody>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td class="small"><?= e(format_date_my((string) $log['created_at'])) ?></td>
                    <td class="small"><?= e($log['actor_email'] ?? 'System') ?></td>
                    <td><code><?= e($log['action']) ?></code></td>
                    <td class="small"><?= e(($log['entity_type'] ?? '-') . ':' . ($log['entity_id'] ?? '-')) ?></td>
                    <td class="small"><?= e($log['ip_address']) ?></td>
                    <td class="small text-muted"><?= e($log['metadata'] ?? '{}') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
