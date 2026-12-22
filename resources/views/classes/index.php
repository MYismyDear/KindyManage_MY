<?php

declare(strict_types=1);

use App\Security\TenantContext;
?>
<div class="row g-4">
    <?php if (TenantContext::hasPermission('classes.manage')): ?>
        <div class="col-lg-4">
            <div class="card km-card p-4 mb-4">
                <h2 class="h6 fw-semibold mb-3"><?= e(t('classes.add')) ?></h2>
                <form method="post" action="/classes">
                    <?= csrf_field() ?>
                    <div class="mb-2">
                        <label class="form-label">Class Name</label>
                        <input type="text" name="name" class="form-control" placeholder="Sunflower K1 / 向日葵班" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Branch</label>
                        <select name="branch_id" class="form-select">
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label"><?= e(t('classes.academic_year')) ?></label>
                            <input type="text" name="academic_year" class="form-control" value="<?= e(gmdate('Y')) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label"><?= e(t('classes.capacity')) ?></label>
                            <input type="number" name="capacity" class="form-control" value="20" min="1" max="100">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Schedule</label>
                        <input type="text" name="schedule" class="form-control" placeholder="Mon-Fri 08:30 - 12:30">
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><?= e(t('classes.add')) ?></button>
                </form>
            </div>

            <div class="card km-card p-4 mb-4">
                <h2 class="h6 fw-semibold mb-3">Assign Teacher to Class</h2>
                <form method="post" action="/classes/assign-teacher">
                    <?= csrf_field() ?>
                    <div class="mb-2">
                        <select name="class_id" class="form-select" required>
                            <?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <select name="teacher_user_id" class="form-select" required>
                            <?php foreach ($teachers as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['full_name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-outline-primary w-100">Assign Teacher</button>
                </form>
            </div>

            <div class="card km-card p-4">
                <h2 class="h6 fw-semibold mb-3">Assign Student to Class</h2>
                <form method="post" action="/classes/assign-student">
                    <?= csrf_field() ?>
                    <div class="mb-2">
                        <select name="class_id" class="form-select" required>
                            <?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <select name="student_id" class="form-select" required>
                            <?php foreach ($students as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['full_name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-outline-success w-100">Assign Student</button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="<?= TenantContext::hasPermission('classes.manage') ? 'col-lg-8' : 'col-12' ?>">
        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('classes.title')) ?></h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Class</th><th>Branch</th><th>Year</th><th>Capacity</th><th>Schedule</th></tr></thead>
                    <tbody>
                    <?php foreach ($classes as $c): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($c['name']) ?></td>
                            <td class="small"><?= e($c['branch_name'] ?? '-') ?></td>
                            <td><?= e($c['academic_year']) ?></td>
                            <td><?= (int) $c['capacity'] ?></td>
                            <td class="small"><?= e($c['schedule'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
