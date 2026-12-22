<?php

declare(strict_types=1);

$locale = current_locale();
$siteUrl = public_site_url();
$loginUrl = system_login_url();
$pagePath = $pagePath ?? '/';
$canonicalUrl = $siteUrl . $pagePath;
$zhUrl = $siteUrl . $pagePath . '?lang=zh-CN';
$enUrl = $siteUrl . $pagePath . '?lang=en';
$pageTitle = $pageTitle ?? t('seo.home_title');
$pageDesc = $pageDesc ?? t('seo.description');
?>
<!doctype html>
<html lang="<?= e($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDesc) ?>">
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">
    <link rel="alternate" hreflang="zh-CN" href="<?= e($zhUrl) ?>">
    <link rel="alternate" hreflang="en" href="<?= e($enUrl) ?>">
    <link rel="alternate" hreflang="x-default" href="<?= e($canonicalUrl) ?>">

    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <meta property="og:description" content="<?= e($pageDesc) ?>">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
    <meta property="og:site_name" content="<?= e(t('brand.name')) ?>">

    <link rel="stylesheet" href="/assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/site.css">
</head>
<body>
<a class="skip-link" href="#main-content"><?= e(t('a11y.skip')) ?></a>

<header class="sticky-top border-bottom km-navbar shadow-sm">
    <nav class="navbar navbar-expand-lg container py-2" aria-label="<?= e(t('a11y.main_nav')) ?>">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-dark" href="/#home">
            <span class="km-brand-badge" aria-hidden="true"><i class="bi bi-mortarboard-fill"></i></span>
            <span>
                <span class="d-block lh-1"><?= e(t('brand.name')) ?></span>
                <small class="text-muted fw-normal fs-6"><?= e(t('brand.subtitle')) ?></small>
            </span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#kmPublicNav"
                aria-controls="kmPublicNav" aria-expanded="false" aria-label="<?= e(t('a11y.toggle_nav')) ?>">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="kmPublicNav">
            <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-2">
                <li class="nav-item"><a class="nav-link fw-medium" href="/#home"><?= e(t('nav.home')) ?></a></li>
                <li class="nav-item"><a class="nav-link fw-medium" href="/#features"><?= e(t('nav.features')) ?></a></li>
                <li class="nav-item"><a class="nav-link fw-medium" href="/#pricing"><?= e(t('nav.pricing')) ?></a></li>
                <li class="nav-item"><a class="nav-link fw-medium" href="/#about"><?= e(t('nav.about')) ?></a></li>
                <li class="nav-item"><a class="nav-link fw-medium" href="/#contact"><?= e(t('nav.contact')) ?></a></li>
            </ul>

            <div class="d-flex flex-column flex-lg-row align-items-stretch align-items-lg-center gap-2">
                <form method="get" action="<?= e($pagePath) ?>" class="d-flex align-items-center">
                    <label for="kmLangSelector" class="visually-hidden"><?= e(t('a11y.lang_switch')) ?></label>
                    <select id="kmLangSelector" name="lang" class="form-select form-select-sm" aria-label="<?= e(t('a11y.lang_switch')) ?>">
                        <option value="zh-CN" <?= $locale === 'zh-CN' ? 'selected' : '' ?>><?= e(t('nav.lang.zh')) ?></option>
                        <option value="en" <?= $locale === 'en' ? 'selected' : '' ?>><?= e(t('nav.lang.en')) ?></option>
                    </select>
                </form>

                <a class="btn btn-km-primary btn-sm px-3 fw-semibold" href="<?= e($loginUrl) ?>">
                    <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>
                    <?= e(t('nav.login')) ?>
                </a>
            </div>
        </div>
    </nav>
</header>
