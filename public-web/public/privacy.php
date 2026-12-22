<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$pagePath = '/privacy.php';
$pageTitle = t('seo.privacy_title');
$pageDesc = t('seo.description');

require dirname(__DIR__) . '/app/layout_header.php';
?>
<main id="main-content" class="container py-5">
    <div class="mx-auto" style="max-width: 820px;">
        <div class="alert alert-warning mb-4" role="note">
            <i class="bi bi-exclamation-triangle me-2" aria-hidden="true"></i><?= e(t('legal.draft_banner')) ?>
        </div>
        <h1 class="fw-bold mb-4"><?= e(t('privacy.title')) ?></h1>
        <section class="mb-4">
            <h2 class="h5 fw-bold"><?= e(t('privacy.s1_title')) ?></h2>
            <p class="text-muted"><?= e(t('privacy.s1_body')) ?></p>
        </section>
        <section class="mb-4">
            <h2 class="h5 fw-bold"><?= e(t('privacy.s2_title')) ?></h2>
            <p class="text-muted"><?= e(t('privacy.s2_body')) ?></p>
        </section>
        <a href="/" class="btn btn-outline-secondary"><?= e(t('error.back_home')) ?></a>
    </div>
</main>
<?php require dirname(__DIR__) . '/app/layout_footer.php'; ?>
