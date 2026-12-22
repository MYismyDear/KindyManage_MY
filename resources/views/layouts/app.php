<?php

declare(strict_types=1);

use App\Helpers\I18n;
use App\Security\TenantContext;

$locale = I18n::getLocale();
$role = TenantContext::isAuthenticated() ? TenantContext::roleSlug() : '';
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
?>
<!doctype html>
<html lang="<?= e($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($title ?? t('app.name')) ?> — <?= e(t('app.name')) ?></title>
    <link rel="stylesheet" href="/assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<div class="d-flex flex-column flex-lg-row min-vh-100">
    <aside class="km-sidebar p-3 d-flex flex-column">
        <div class="d-flex align-items-center justify-content-between mb-4">
            <a href="/dashboard" class="text-white text-decoration-none fw-bold fs-5">
                <i class="bi bi-mortarboard-fill text-warning me-2"></i>KindyManage MY
            </a>
        </div>

        <ul class="nav flex-column mb-auto">
            <li class="nav-item">
                <a class="nav-link <?= $currentPath === '/dashboard' ? 'active' : '' ?>" href="/dashboard">
                    <i class="bi bi-speedometer2 me-2"></i><?= e(t('nav.dashboard')) ?>
                </a>
            </li>

            <?php if ($role === 'super_admin'): ?>
                <li class="nav-item">
                    <a class="nav-link <?= str_starts_with($currentPath, '/platform') ? 'active' : '' ?>" href="/platform">
                        <i class="bi bi-shield-lock me-2"></i><?= e(t('nav.super_admin')) ?>
                    </a>
                </li>
            <?php else: ?>
                <?php if (TenantContext::hasPermission('org.manage')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/organization' ? 'active' : '' ?>" href="/organization"><i class="bi bi-building me-2"></i><?= e(t('nav.organization')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('branches.manage')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/branches' ? 'active' : '' ?>" href="/branches"><i class="bi bi-diagram-3 me-2"></i><?= e(t('nav.branches')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('staff.manage')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/staff' ? 'active' : '' ?>" href="/staff"><i class="bi bi-people me-2"></i><?= e(t('nav.staff')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('classes.view_assigned')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/classes' ? 'active' : '' ?>" href="/classes"><i class="bi bi-easel me-2"></i><?= e(t('nav.classes')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('students.view')): ?>
                    <li class="nav-item"><a class="nav-link <?= str_starts_with($currentPath, '/students') ? 'active' : '' ?>" href="/students"><i class="bi bi-person-badge me-2"></i><?= e(t('nav.students')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('guardians.manage')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/guardians' ? 'active' : '' ?>" href="/guardians"><i class="bi bi-house-heart me-2"></i><?= e(t('nav.guardians')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('attendance.view')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/attendance' ? 'active' : '' ?>" href="/attendance"><i class="bi bi-calendar-check me-2"></i><?= e(t('nav.attendance')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('reports.view')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/daily-reports' ? 'active' : '' ?>" href="/daily-reports"><i class="bi bi-journal-text me-2"></i><?= e(t('nav.daily_reports')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('finance.view')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/finance' ? 'active' : '' ?>" href="/finance"><i class="bi bi-cash-coin me-2"></i><?= e(t('nav.finance')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('email.send')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/emails' ? 'active' : '' ?>" href="/emails"><i class="bi bi-envelope-paper me-2"></i><?= e(t('nav.email')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('announcements.view')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/announcements' ? 'active' : '' ?>" href="/announcements"><i class="bi bi-megaphone me-2"></i><?= e(t('nav.announcements')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('subscription.manage')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/subscription' ? 'active' : '' ?>" href="/subscription"><i class="bi bi-credit-card me-2"></i><?= e(t('nav.subscription')) ?></a></li>
                <?php endif; ?>
                <?php if (TenantContext::hasPermission('audit.view')): ?>
                    <li class="nav-item"><a class="nav-link <?= $currentPath === '/audit-logs' ? 'active' : '' ?>" href="/audit-logs"><i class="bi bi-activity me-2"></i><?= e(t('nav.audit_logs')) ?></a></li>
                <?php endif; ?>
            <?php endif; ?>
        </ul>

        <hr class="border-secondary">
        <div class="small mb-2 text-light-emphasis">
            <a href="/profile" class="text-decoration-none text-light">
                <i class="bi bi-person-circle me-1"></i>
                <?= e(TenantContext::isAuthenticated() ? TenantContext::user()['full_name'] : '') ?>
                <span class="badge bg-secondary ms-1"><?= e($role) ?></span>
            </a>
        </div>
        <form method="post" action="/logout">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-outline-light w-100">
                <i class="bi bi-box-arrow-right me-1"></i><?= e(t('nav.logout')) ?>
            </button>
        </form>
    </aside>

    <div class="flex-grow-1 d-flex flex-column">
        <header class="bg-white border-bottom px-4 py-2 d-flex justify-content-between align-items-center">
            <h1 class="h5 mb-0 fw-semibold"><?= e($title ?? t('app.name')) ?></h1>
            <div class="d-flex align-items-center gap-2">
                <form method="post" action="/lang" class="d-flex align-items-center gap-1">
                    <?= csrf_field() ?>
                    <input type="hidden" name="locale" value="<?= $locale === 'en' ? 'zh-CN' : 'en' ?>">
                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-translate me-1"></i><?= $locale === 'en' ? '切换到中文' : 'Switch to English' ?>
                    </button>
                </form>
            </div>
        </header>

        <main class="p-4 flex-grow-1">
            <?php foreach ($flashes ?? [] as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
                    <?= e($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endforeach; ?>

            <?= $content ?>
        </main>
    </div>
</div>
<script src="/assets/vendor/bootstrap/bootstrap.bundle.min.js" nonce="<?= e(csp_nonce()) ?>"></script>
<script src="/assets/vendor/chartjs/chart.umd.min.js" nonce="<?= e(csp_nonce()) ?>"></script>
<script src="/assets/js/app.js" nonce="<?= e(csp_nonce()) ?>"></script>
</body>
</html>
