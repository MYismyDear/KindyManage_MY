<?php

declare(strict_types=1);

use App\Security\TenantContext;
?>
<div class="row g-4">
    <?php if (TenantContext::hasPermission('students.manage')): ?>
        <div class="col-lg-4">
            <div class="card km-card p-4">
                <h2 class="h6 fw-semibold mb-3"><?= e(t('students.add')) ?></h2>
                <form method="post" action="/students" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="mb-2">
                        <label class="form-label"><?= e(t('students.full_name')) ?></label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label"><?= e(t('students.dob')) ?></label>
                            <input type="date" name="date_of_birth" class="form-control" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label"><?= e(t('students.gender')) ?></label>
                            <select name="gender" class="form-select">
                                <option value="male">Male / 男</option>
                                <option value="female">Female / 女</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Branch</label>
                            <select name="branch_id" class="form-select">
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Class</label>
                            <select name="class_id" class="form-select">
                                <option value="">-- Optional --</option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label"><?= e(t('students.enrollment_date')) ?></label>
                        <input type="date" name="enrollment_date" class="form-control" value="<?= e(gmdate('Y-m-d')) ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label"><?= e(t('students.emergency_contact')) ?></label>
                        <input type="text" name="emergency_contact" class="form-control" placeholder="Name &amp; +60...">
                    </div>
                    <div class="mb-2">
                        <label class="form-label"><?= e(t('students.medical_notes')) ?></label>
                        <textarea name="medical_notes" class="form-control" rows="2" placeholder="Encrypted at rest"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= e(t('students.photo')) ?></label>
                        <input type="file" name="photo" class="form-control" accept="image/png,image/jpeg,image/webp">
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><?= e(t('students.add')) ?></button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="<?= TenantContext::hasPermission('students.manage') ? 'col-lg-8' : 'col-12' ?>">
        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('students.title')) ?> (<?= count($students) ?>)</h2>
            <?php if (empty($students)): ?>
                <p class="text-muted small"><?= e(t('common.no_records')) ?></p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Photo</th><th><?= e(t('students.code')) ?></th><th><?= e(t('students.full_name')) ?></th><th>DOB</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($students as $st): ?>
                            <tr>
                                <td>
                                    <?php if (!empty($st['photo_path'])): ?>
                                        <img src="/files?type=student_photo&id=<?= (int) $st['id'] ?>" alt="" class="km-avatar">
                                    <?php else: ?>
                                        <span class="badge bg-light text-secondary border"><i class="bi bi-person"></i></span>
                                    <?php endif; ?>
                                </td>
                                <td class="font-monospace small"><?= e($st['student_code']) ?></td>
                                <td class="fw-semibold"><?= e($st['full_name']) ?></td>
                                <td class="small"><?= e($st['date_of_birth']) ?></td>
                                <td><span class="badge bg-success"><?= e($st['status']) ?></span></td>
                                <td><a href="/students/<?= (int) $st['id'] ?>" class="btn btn-sm btn-outline-primary"><?= e(t('common.view')) ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
