<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

http_response_code(404);
$pagePath = '/404.php';
$pageTitle = t('seo.404_title');
$pageDesc = t('seo.description');

require dirname(__DIR__) . '/app/layout_header.php';
?>
<main id="main-content" class="container py-5 text-center">
    <div class="py-5">
        <div class="display-3 fw-bold text-secondary mb-2">404</div>
        <h1 class="h3 fw-bold mb-3"><?= e(t('error.404_heading')) ?></h1>
        <p class="text-muted mb-4"><?= e(t('error.404_body')) ?></p>
        <div class="d-flex justify-content-center gap-3">
            <a href="/" class="btn btn-km-primary"><?= e(t('error.back_home')) ?></a>
            <a href="<?= e(system_login_url()) ?>" class="btn btn-outline-dark"><?= e(t('nav.login')) ?></a>
        </div>
    </div>
</main>
<?php require dirname(__DIR__) . '/app/layout_footer.php'; ?>
