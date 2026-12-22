<?php

declare(strict_types=1);

$loginUrl = system_login_url();
?>
<footer class="km-footer py-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="fw-bold text-white fs-5 mb-2">
                    <i class="bi bi-mortarboard-fill text-warning me-2" aria-hidden="true"></i>
                    <?= e(t('brand.name')) ?>
                </div>
                <p class="small mb-3"><?= e(t('footer.desc')) ?></p>
                <a class="btn btn-sm btn-outline-light" href="<?= e($loginUrl) ?>">
                    <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>
                    <?= e(t('nav.login')) ?>
                </a>
            </div>

            <div class="col-6 col-lg-2">
                <h2 class="h6 text-white fw-semibold mb-3"><?= e(t('footer.product')) ?></h2>
                <ul class="list-unstyled small d-grid gap-2">
                    <li><a href="/#features"><?= e(t('nav.features')) ?></a></li>
                    <li><a href="/#pricing"><?= e(t('nav.pricing')) ?></a></li>
                    <li><a href="<?= e($loginUrl) ?>"><?= e(t('nav.login')) ?></a></li>
                </ul>
            </div>

            <div class="col-6 col-lg-2">
                <h2 class="h6 text-white fw-semibold mb-3"><?= e(t('footer.company')) ?></h2>
                <ul class="list-unstyled small d-grid gap-2">
                    <li><a href="/#about"><?= e(t('nav.about')) ?></a></li>
                    <li><a href="/#contact"><?= e(t('nav.contact')) ?></a></li>
                </ul>
            </div>

            <div class="col-lg-4">
                <h2 class="h6 text-white fw-semibold mb-3"><?= e(t('footer.legal')) ?></h2>
                <ul class="list-unstyled small d-grid gap-2 mb-2">
                    <li><a href="/privacy.php"><?= e(t('footer.privacy')) ?></a></li>
                    <li><a href="/terms.php"><?= e(t('footer.terms')) ?></a></li>
                </ul>
                <p class="small text-secondary mb-0"><?= e(t('footer.legal_note')) ?></p>
            </div>
        </div>

        <hr class="border-secondary my-4">
        <div class="small text-secondary text-center"><?= e(t('footer.copyright')) ?></div>
    </div>
</footer>

<script src="/assets/vendor/bootstrap/bootstrap.bundle.min.js" nonce="<?= e(csp_nonce()) ?>"></script>
<script src="/assets/js/site.js" nonce="<?= e(csp_nonce()) ?>"></script>
</body>
</html>
