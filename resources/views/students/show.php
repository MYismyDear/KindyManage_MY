<?php

declare(strict_types=1);

use App\Security\TenantContext;
?>
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card km-card p-4 mb-4">
            <div class="d-flex align-items-center gap-3 mb-3">
                <?php if (!empty($student['photo_path'])): ?>
                    <img src="/files?type=student_photo&id=<?= (int) $student['id'] ?>" alt="" class="km-avatar">
                <?php endif; ?>
                <div>
                    <h2 class="h5 mb-0"><?= e($student['full_name']) ?></h2>
                    <div class="small text-muted font-monospace"><?= e($student['student_code']) ?></div>
                </div>
            </div>
            <dl class="row small mb-0">
                <dt class="col-5">DOB / Gender</dt><dd class="col-7"><?= e($student['date_of_birth']) ?> (<?= e($student['gender']) ?>)</dd>
                <dt class="col-5">Enrollment</dt><dd class="col-7"><?= e($student['enrollment_date']) ?></dd>
                <dt class="col-5">Emergency Contact</dt><dd class="col-7"><?= e($student['emergency_contact'] ?? '-') ?></dd>
                <dt class="col-5">Medical Notes</dt><dd class="col-7 text-danger"><?= e($medicalNotes !== '' ? $medicalNotes : 'None') ?></dd>
            </dl>

            <?php if (TenantContext::hasPermission('students.manage')): ?>
                <hr>
                <form method="post" action="/students/<?= (int) $student['id'] ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="mb-2">
                        <label class="form-label small"><?= e(t('students.full_name')) ?></label>
                        <input type="text" name="full_name" class="form-control form-control-sm" value="<?= e($student['full_name']) ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small"><?= e(t('students.medical_notes')) ?></label>
                        <textarea name="medical_notes" class="form-control form-control-sm" rows="2"><?= e($medicalNotes) ?></textarea>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small"><?= e(t('common.status')) ?></label>
                        <select name="status" class="form-select form-select-sm">
                            <?php foreach (['active', 'inactive', 'graduated', 'archived'] as $st): ?>
                                <option value="<?= $st ?>" <?= $student['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary"><?= e(t('common.save')) ?></button>
                </form>
            <?php endif; ?>
        </div>

        <div class="card km-card p-4">
            <h3 class="h6 fw-semibold mb-2">Linked Guardians</h3>
            <?php if (empty($guardians)): ?>
                <p class="small text-muted mb-0">No guardians linked yet.</p>
            <?php else: ?>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($guardians as $g): ?>
                        <li class="list-group-item px-0">
                            <div class="fw-semibold"><?= e($g['full_name']) ?> (<?= e($g['relationship']) ?>)</div>
                            <div class="text-muted"><?= e($g['primary_email']) ?> &bull; <?= e($g['phone']) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card km-card p-4 mb-4">
            <h3 class="h6 fw-semibold mb-3">Recent Attendance</h3>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead><tr><th>Date</th><th>Status</th><th>Remarks</th></tr></thead>
                    <tbody>
                    <?php foreach ($attendance as $a): ?>
                        <tr>
                            <td><?= e($a['attendance_date']) ?></td>
                            <td><span class="badge bg-secondary"><?= e($a['status']) ?></span></td>
                            <td class="small"><?= e($a['remarks'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card km-card p-4">
            <h3 class="h6 fw-semibold mb-3">Recent Daily Reports</h3>
            <?php foreach ($reports as $r): ?>
                <div class="border-bottom pb-2 mb-2 small">
                    <div class="fw-semibold"><?= e($r['report_date']) ?> &mdash; Mood: <?= e($r['mood'] ?: '-') ?> (by <?= e($r['teacher_name']) ?>)</div>
                    <div>Meals: <?= e($r['meals'] ?: '-') ?> | Nap: <?= e((string) ($r['nap_minutes'] ?? 0)) ?> mins</div>
                    <div class="text-muted"><?= e($r['teacher_remarks'] ?? '') ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
