<?php

declare(strict_types=1);

use App\Helpers\I18n;

$locale = I18n::getLocale();
?>
<!doctype html>
<html lang="<?= e($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? t('app.name')) ?> — <?= e(t('app.name')) ?></title>
    <link rel="stylesheet" href="/assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body class="km-auth-bg d-flex align-items-center justify-content-center py-5">
<div class="container">
    <div class="d-flex justify-content-end mb-3">
        <form method="post" action="/lang">
            <?= csrf_field() ?>
            <input type="hidden" name="locale" value="<?= $locale === 'en' ? 'zh-CN' : 'en' ?>">
            <button type="submit" class="btn btn-sm btn-outline-light">
                <i class="bi bi-translate me-1"></i><?= $locale === 'en' ? '简体中文' : 'English' ?>
            </button>
        </form>
    </div>
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="card km-card p-4">
                <div class="text-center mb-3">
                    <div class="fw-bold fs-4 text-dark"><i class="bi bi-mortarboard-fill text-warning me-2"></i>KindyManage MY</div>
                    <div class="text-muted small"><?= e(t('app.tagline')) ?></div>
                </div>
                <?php foreach ($flashes ?? [] as $flash): ?>
                    <div class="alert alert-<?= e($flash['type']) ?> small"><?= e($flash['message']) ?></div>
                <?php endforeach; ?>
                <?= $content ?>
            </div>
        </div>
    </div>
</div>
<script src="/assets/vendor/bootstrap/bootstrap.bundle.min.js" nonce="<?= e(csp_nonce()) ?>"></script>
</body>
</html>
