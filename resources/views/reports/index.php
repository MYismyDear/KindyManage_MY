<?php

declare(strict_types=1);

use App\Security\TenantContext;
?>
<div class="row g-4">
    <?php if (TenantContext::hasPermission('reports.create')): ?>
        <div class="col-lg-5">
            <div class="card km-card p-4">
                <h2 class="h6 fw-semibold mb-3"><?= e(t('reports.add')) ?></h2>
                <form method="post" action="/daily-reports" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="row g-2 mb-2">
                        <div class="col-7">
                            <label class="form-label">Student</label>
                            <select name="student_id" class="form-select" required>
                                <?php foreach ($students as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['full_name']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-5">
                            <label class="form-label"><?= e(t('common.date')) ?></label>
                            <input type="date" name="report_date" class="form-control" value="<?= e(gmdate('Y-m-d')) ?>" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label"><?= e(t('reports.meals')) ?></label>
                            <input type="text" name="meals" class="form-control" placeholder="Porridge, fruit">
                        </div>
                        <div class="col-6">
                            <label class="form-label"><?= e(t('reports.food_intake')) ?></label>
                            <input type="text" name="food_intake" class="form-control" placeholder="Finished / Half">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label"><?= e(t('reports.nap_minutes')) ?></label>
                            <input type="number" name="nap_minutes" class="form-control" value="60" min="0" max="300">
                        </div>
                        <div class="col-6">
                            <label class="form-label"><?= e(t('reports.mood')) ?></label>
                            <input type="text" name="mood" class="form-control" placeholder="Happy / Calm">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label"><?= e(t('reports.activities')) ?></label>
                        <textarea name="activities" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="mb-2">
                        <label class="form-label"><?= e(t('reports.learning_progress')) ?></label>
                        <textarea name="learning_progress" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="mb-2">
                        <label class="form-label"><?= e(t('reports.remarks')) ?></label>
                        <textarea name="teacher_remarks" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Optional Activity Photo</label>
                        <input type="file" name="photo" class="form-control" accept="image/png,image/jpeg,image/webp">
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><?= e(t('common.save')) ?></button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="<?= TenantContext::hasPermission('reports.create') ? 'col-lg-7' : 'col-12' ?>">
        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('reports.title')) ?></h2>
            <?php if (empty($reports)): ?>
                <p class="text-muted small"><?= e(t('common.no_records')) ?></p>
            <?php else: ?>
                <?php foreach ($reports as $r): ?>
                    <div class="border rounded p-3 mb-3">
                        <div class="d-flex justify-content-between">
                            <strong><?= e($r['student_name']) ?></strong>
                            <span class="small text-muted"><?= e($r['report_date']) ?> &bull; <?= e($r['teacher_name']) ?></span>
                        </div>
                        <div class="small mt-1">
                            <span class="badge bg-light text-dark border">Mood: <?= e($r['mood'] ?: '-') ?></span>
                            <span class="badge bg-light text-dark border">Meals: <?= e($r['meals'] ?: '-') ?> (<?= e($r['food_intake'] ?: '-') ?>)</span>
                            <span class="badge bg-light text-dark border">Nap: <?= e((string) ($r['nap_minutes'] ?? 0)) ?>m</span>
                        </div>
                        <p class="small mb-1 mt-2"><strong>Activities:</strong> <?= e($r['activities'] ?: '-') ?></p>
                        <p class="small mb-1"><strong>Learning:</strong> <?= e($r['learning_progress'] ?: '-') ?></p>
                        <p class="small text-muted mb-0"><strong>Remarks:</strong> <?= e($r['teacher_remarks'] ?: '-') ?></p>
                        <?php if (!empty($r['photo_id'])): ?>
                            <div class="mt-2">
                                <img src="/files?type=report_photo&id=<?= (int) $r['photo_id'] ?>" alt="Report Photo" class="img-fluid rounded" style="max-height:180px;">
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
