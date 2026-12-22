<?php

declare(strict_types=1);

use App\Helpers\I18n;

$cards = $metrics['cards'] ?? [];
$chart = $metrics['chart'] ?? ['labels' => [], 'values' => []];
$locale = I18n::getLocale();
?>
<div class="row g-3 mb-4">
    <?php foreach ($cards as $key => $val): ?>
        <div class="col-sm-6 col-xl-3">
            <div class="card km-card km-stat-card p-3 h-100">
                <div class="text-muted small text-uppercase"><?= e(str_replace('_', ' ', (string) $key)) ?></div>
                <div class="fs-3 fw-bold mt-1">
                    <?php if (str_contains((string) $key, 'fee') || str_contains((string) $key, 'revenue') || str_contains((string) $key, 'income') || str_contains((string) $key, 'balance')): ?>
                        <?= e(format_myr($val)) ?>
                    <?php else: ?>
                        <?= e((string) $val) ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card km-card p-4 h-100">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('nav.dashboard')) ?> — Overview</h2>
            <canvas id="kmDashboardChart"
                    height="150"
                    data-series-label="<?= e(t('nav.dashboard')) ?>"
                    data-labels="<?= e(safe_json($chart['labels'])) ?>"
                    data-values="<?= e(safe_json($chart['values'])) ?>"></canvas>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card km-card p-4 mb-4">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('nav.announcements')) ?></h2>
            <?php if (empty($announcements)): ?>
                <p class="text-muted small mb-0"><?= e(t('common.no_records')) ?></p>
            <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($announcements as $ann): ?>
                        <li class="list-group-item px-0">
                            <div class="fw-semibold small"><?= e($locale === 'zh-CN' ? $ann['title_zh'] : $ann['title_en']) ?></div>
                            <div class="text-muted small"><?= e(format_date_my((string) $ann['published_at'])) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3">Upcoming Events</h2>
            <?php if (empty($events)): ?>
                <p class="text-muted small mb-0"><?= e(t('common.no_records')) ?></p>
            <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($events as $ev): ?>
                        <li class="list-group-item px-0">
                            <div class="fw-semibold small"><?= e($locale === 'zh-CN' ? $ev['title_zh'] : $ev['title_en']) ?></div>
                            <div class="text-muted small">
                                <i class="bi bi-geo-alt me-1"></i><?= e($ev['location'] ?: '-') ?>
                                &bull; <?= e(format_date_my((string) $ev['start_at'])) ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>
