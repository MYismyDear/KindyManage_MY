<div class="card km-card p-4">
    <h2 class="h6 fw-semibold mb-3"><?= e(t('attendance.title')) ?></h2>
    <?php if (empty($records)): ?>
        <p class="text-muted small mb-0"><?= e(t('common.no_records')) ?></p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead><tr><th>Date</th><th>Student</th><th>Class</th><th>Status</th><th>Remarks</th></tr></thead>
                <tbody>
                <?php foreach ($records as $r): ?>
                    <tr>
                        <td><?= e($r['attendance_date']) ?></td>
                        <td class="fw-semibold"><?= e($r['student_name']) ?></td>
                        <td><?= e($r['class_name']) ?></td>
                        <td><span class="badge bg-info text-dark"><?= e($r['status']) ?></span></td>
                        <td class="small"><?= e($r['remarks'] ?? '-') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
