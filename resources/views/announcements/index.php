<?php

declare(strict_types=1);

use App\Helpers\I18n;
use App\Security\TenantContext;

$locale = I18n::getLocale();
?>
<div class="row g-4">
    <?php if (TenantContext::hasPermission('announcements.manage')): ?>
        <div class="col-lg-5">
            <div class="card km-card p-4 mb-4">
                <h2 class="h6 fw-semibold mb-3">Publish Announcement</h2>
                <form method="post" action="/announcements">
                    <?= csrf_field() ?>
                    <div class="mb-2"><input type="text" name="title_en" class="form-control form-control-sm" placeholder="Title (English)" required></div>
                    <div class="mb-2"><input type="text" name="title_zh" class="form-control form-control-sm" placeholder="标题（简体中文）"></div>
                    <div class="mb-2"><textarea name="body_en" class="form-control form-control-sm" rows="2" placeholder="Content (English)" required></textarea></div>
                    <div class="mb-2"><textarea name="body_zh" class="form-control form-control-sm" rows="2" placeholder="内容（简体中文）"></textarea></div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <select name="branch_id" class="form-select form-select-sm">
                                <option value="">All Branches</option>
                                <?php foreach ($branches as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <select name="target_class_id" class="form-select form-select-sm">
                                <option value="">All Classes</option>
                                <?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary w-100">Publish</button>
                </form>
            </div>

            <div class="card km-card p-4">
                <h2 class="h6 fw-semibold mb-3">Create School Event</h2>
                <form method="post" action="/events">
                    <?= csrf_field() ?>
                    <div class="mb-2"><input type="text" name="title_en" class="form-control form-control-sm" placeholder="Event Title (EN)" required></div>
                    <div class="mb-2"><input type="text" name="title_zh" class="form-control form-control-sm" placeholder="活动名称（中文）"></div>
                    <div class="mb-2"><input type="text" name="location" class="form-control form-control-sm" placeholder="Location"></div>
                    <div class="row g-2 mb-2">
                        <div class="col-6"><input type="datetime-local" name="start_at" class="form-control form-control-sm" required></div>
                        <div class="col-6"><input type="datetime-local" name="end_at" class="form-control form-control-sm"></div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-success w-100">Add Event</button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="<?= TenantContext::hasPermission('announcements.manage') ? 'col-lg-7' : 'col-12' ?>">
        <div class="card km-card p-4 mb-4">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('nav.announcements')) ?></h2>
            <?php foreach ($announcements as $a): ?>
                <div class="border-bottom pb-2 mb-2">
                    <div class="fw-semibold"><?= e($locale === 'zh-CN' ? $a['title_zh'] : $a['title_en']) ?></div>
                    <div class="small"><?= nl2br(e($locale === 'zh-CN' ? $a['body_zh'] : $a['body_en'])) ?></div>
                    <div class="text-muted small"><?= e(format_date_my((string) $a['published_at'])) ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3">School Calendar Events</h2>
            <?php foreach ($events as $ev): ?>
                <div class="border-bottom pb-2 mb-2 small">
                    <div class="fw-semibold"><?= e($locale === 'zh-CN' ? $ev['title_zh'] : $ev['title_en']) ?></div>
                    <div class="text-muted"><?= e($ev['location'] ?: '-') ?> &bull; <?= e(format_date_my((string) $ev['start_at'])) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
