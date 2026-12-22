<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/contact_handler.php';

$contactResult = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $contactResult = handle_contact_submission();
}

$pagePath = '/';
$pageTitle = t('seo.home_title');
$pageDesc = t('seo.description');
$loginUrl = system_login_url();
$old = $contactResult['old'] ?? [];

require dirname(__DIR__) . '/app/layout_header.php';
?>
<main id="main-content">
    <!-- Hero Section -->
    <section id="home" class="km-hero py-5">
        <div class="container py-lg-4">
            <div class="row align-items-center g-4">
                <div class="col-lg-7">
                    <span class="badge bg-warning text-dark mb-3 px-3 py-2 fw-semibold"><?= e(t('hero.badge')) ?></span>
                    <h1 class="display-5 fw-bold mb-3"><?= e(t('hero.title')) ?></h1>
                    <p class="lead text-white-50 mb-4"><?= e(t('hero.subtitle')) ?></p>
                    <div class="d-flex flex-wrap gap-3 mb-4">
                        <a href="#contact" class="btn btn-warning btn-lg fw-semibold px-4"><?= e(t('hero.cta_primary')) ?></a>
                        <a href="<?= e($loginUrl) ?>" class="btn btn-outline-light btn-lg px-4">
                            <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i><?= e(t('hero.cta_secondary')) ?>
                        </a>
                    </div>
                    <ul class="list-unstyled d-flex flex-column flex-sm-row flex-wrap gap-3 small text-white-75 mb-0">
                        <li><i class="bi bi-check-circle-fill text-warning me-1" aria-hidden="true"></i><?= e(t('hero.trust_1')) ?></li>
                        <li><i class="bi bi-shield-lock-fill text-warning me-1" aria-hidden="true"></i><?= e(t('hero.trust_2')) ?></li>
                        <li><i class="bi bi-tag-fill text-warning me-1" aria-hidden="true"></i><?= e(t('hero.trust_3')) ?></li>
                    </ul>
                </div>

                <div class="col-lg-5">
                    <div class="km-hero-card p-4">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <span class="fw-semibold"><?= e(t('hero.card_title')) ?></span>
                            <i class="bi bi-stars text-warning fs-5" aria-hidden="true"></i>
                        </div>
                        <ul class="list-unstyled d-grid gap-3 mb-0 small">
                            <li class="d-flex gap-2 align-items-start"><i class="bi bi-calendar2-check text-warning fs-5" aria-hidden="true"></i><span><?= e(t('hero.card_item1')) ?></span></li>
                            <li class="d-flex gap-2 align-items-start"><i class="bi bi-journal-richtext text-warning fs-5" aria-hidden="true"></i><span><?= e(t('hero.card_item2')) ?></span></li>
                            <li class="d-flex gap-2 align-items-start"><i class="bi bi-receipt text-warning fs-5" aria-hidden="true"></i><span><?= e(t('hero.card_item3')) ?></span></li>
                            <li class="d-flex gap-2 align-items-start"><i class="bi bi-envelope-check text-warning fs-5" aria-hidden="true"></i><span><?= e(t('hero.card_item4')) ?></span></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section id="features" class="km-section">
        <div class="container">
            <div class="text-center mx-auto mb-5 km-section-head">
                <p class="km-eyebrow mb-2"><?= e(t('features.eyebrow')) ?></p>
                <h2 class="fw-bold mb-3"><?= e(t('features.title')) ?></h2>
                <p class="text-muted mb-0"><?= e(t('features.subtitle')) ?></p>
            </div>

            <div class="row g-4">
                <?php
                $features = [
                    ['bi-people', 'features.f1_title', 'features.f1_desc'],
                    ['bi-calendar-check', 'features.f2_title', 'features.f2_desc'],
                    ['bi-journal-text', 'features.f3_title', 'features.f3_desc'],
                    ['bi-cash-coin', 'features.f4_title', 'features.f4_desc'],
                    ['bi-envelope-paper', 'features.f5_title', 'features.f5_desc'],
                    ['bi-shield-check', 'features.f6_title', 'features.f6_desc'],
                ];
                foreach ($features as [$icon, $titleKey, $descKey]):
                ?>
                    <div class="col-md-6 col-lg-4">
                        <article class="card km-card p-4 h-100">
                            <div class="km-feature-icon mb-3" aria-hidden="true"><i class="bi <?= e($icon) ?>"></i></div>
                            <h3 class="h5 fw-bold"><?= e(t($titleKey)) ?></h3>
                            <p class="text-muted small mb-0"><?= e(t($descKey)) ?></p>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Pricing Section -->
    <section id="pricing" class="km-section km-section-alt">
        <div class="container">
            <div class="text-center mx-auto mb-4 km-section-head">
                <p class="km-eyebrow mb-2"><?= e(t('pricing.eyebrow')) ?></p>
                <h2 class="fw-bold mb-3"><?= e(t('pricing.title')) ?></h2>
                <div class="alert alert-warning d-inline-block small py-2 px-3 mb-0" role="note">
                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i><?= e(t('pricing.disclaimer')) ?>
                </div>
            </div>

            <div class="row g-4 align-items-stretch mt-2">
                <div class="col-lg-4">
                    <div class="card km-card p-4 h-100 bg-white">
                        <h3 class="h5 fw-bold"><?= e(t('pricing.starter_name')) ?></h3>
                        <div class="my-3">
                            <span class="display-6 fw-bold text-dark"><?= e(t('pricing.starter_price')) ?></span>
                            <span class="text-muted"><?= e(t('pricing.per_month')) ?></span>
                        </div>
                        <p class="fw-semibold text-success small mb-3"><?= e(t('pricing.starter_limit')) ?></p>
                        <ul class="list-unstyled small text-muted d-grid gap-2 mb-4">
                            <li><i class="bi bi-check2 text-success me-2" aria-hidden="true"></i><?= e(t('pricing.starter_f1')) ?></li>
                            <li><i class="bi bi-check2 text-success me-2" aria-hidden="true"></i><?= e(t('pricing.starter_f2')) ?></li>
                            <li><i class="bi bi-check2 text-success me-2" aria-hidden="true"></i><?= e(t('pricing.starter_f3')) ?></li>
                        </ul>
                        <a href="#contact" class="btn btn-outline-dark mt-auto w-100" data-select-plan="Starter (RM39/mo)"><?= e(t('pricing.cta')) ?></a>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card km-card km-pricing-featured p-4 h-100 bg-white">
                        <span class="badge bg-warning text-dark align-self-start mb-2"><?= e(t('pricing.basic_badge')) ?></span>
                        <h3 class="h5 fw-bold"><?= e(t('pricing.basic_name')) ?></h3>
                        <div class="my-3">
                            <span class="display-6 fw-bold text-dark"><?= e(t('pricing.basic_price')) ?></span>
                            <span class="text-muted"><?= e(t('pricing.per_month')) ?></span>
                        </div>
                        <p class="fw-semibold text-success small mb-3"><?= e(t('pricing.basic_limit')) ?></p>
                        <ul class="list-unstyled small text-muted d-grid gap-2 mb-4">
                            <li><i class="bi bi-check2 text-success me-2" aria-hidden="true"></i><?= e(t('pricing.basic_f1')) ?></li>
                            <li><i class="bi bi-check2 text-success me-2" aria-hidden="true"></i><?= e(t('pricing.basic_f2')) ?></li>
                            <li><i class="bi bi-check2 text-success me-2" aria-hidden="true"></i><?= e(t('pricing.basic_f3')) ?></li>
                        </ul>
                        <a href="#contact" class="btn btn-km-primary mt-auto w-100 fw-semibold" data-select-plan="Basic (RM79/mo)"><?= e(t('pricing.cta')) ?></a>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card km-card p-4 h-100 bg-white">
                        <h3 class="h5 fw-bold"><?= e(t('pricing.pro_name')) ?></h3>
                        <div class="my-3">
                            <span class="display-6 fw-bold text-dark"><?= e(t('pricing.pro_price')) ?></span>
                            <span class="text-muted"><?= e(t('pricing.per_month')) ?></span>
                        </div>
                        <p class="fw-semibold text-success small mb-3"><?= e(t('pricing.pro_limit')) ?></p>
                        <ul class="list-unstyled small text-muted d-grid gap-2 mb-4">
                            <li><i class="bi bi-check2 text-success me-2" aria-hidden="true"></i><?= e(t('pricing.pro_f1')) ?></li>
                            <li><i class="bi bi-check2 text-success me-2" aria-hidden="true"></i><?= e(t('pricing.pro_f2')) ?></li>
                            <li><i class="bi bi-check2 text-success me-2" aria-hidden="true"></i><?= e(t('pricing.pro_f3')) ?></li>
                        </ul>
                        <a href="#contact" class="btn btn-outline-dark mt-auto w-100" data-select-plan="Professional (RM149/mo)"><?= e(t('pricing.cta')) ?></a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- About Section -->
    <section id="about" class="km-section">
        <div class="container">
            <div class="row align-items-center g-4">
                <div class="col-lg-6">
                    <p class="km-eyebrow mb-2"><?= e(t('about.eyebrow')) ?></p>
                    <h2 class="fw-bold mb-3"><?= e(t('about.title')) ?></h2>
                    <p class="text-muted"><?= e(t('about.p1')) ?></p>
                    <p class="text-muted mb-0"><?= e(t('about.p2')) ?></p>
                </div>
                <div class="col-lg-6">
                    <div class="row g-3">
                        <div class="col-sm-4">
                            <div class="card km-card p-3 text-center h-100">
                                <div class="fs-4 fw-bold text-dark mb-1"><?= e(t('about.stat1_val')) ?></div>
                                <div class="small text-muted"><?= e(t('about.stat1_lbl')) ?></div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="card km-card p-3 text-center h-100">
                                <div class="fs-4 fw-bold text-dark mb-1"><?= e(t('about.stat2_val')) ?></div>
                                <div class="small text-muted"><?= e(t('about.stat2_lbl')) ?></div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="card km-card p-3 text-center h-100">
                                <div class="fs-4 fw-bold text-dark mb-1"><?= e(t('about.stat3_val')) ?></div>
                                <div class="small text-muted"><?= e(t('about.stat3_lbl')) ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Contact Section -->
    <section id="contact" class="km-section km-section-alt">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="card km-card p-4 p-md-5 bg-white">
                        <p class="km-eyebrow mb-2"><?= e(t('contact.eyebrow')) ?></p>
                        <h2 class="fw-bold mb-2"><?= e(t('contact.title')) ?></h2>
                        <p class="text-muted small mb-4"><?= e(t('contact.subtitle')) ?></p>

                        <?php if ($contactResult !== null): ?>
                            <div class="alert alert-<?= e($contactResult['type']) ?> mb-4" role="status" aria-live="polite">
                                <?= e($contactResult['message']) ?>
                            </div>
                        <?php endif; ?>

                        <form id="kmContactForm" method="post" action="/#contact" novalidate>
                            <?= csrf_field() ?>
                            <!-- Honeypot anti-spam trap -->
                            <div class="km-hp" aria-hidden="true">
                                <label for="websiteUrl">Website</label>
                                <input type="text" id="websiteUrl" name="website_url" tabindex="-1" autocomplete="off">
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="contactName" class="form-label fw-medium"><?= e(t('contact.name')) ?></label>
                                    <input type="text" id="contactName" name="name" class="form-control" required
                                           value="<?= e($old['name'] ?? '') ?>" placeholder="<?= e(t('contact.name_ph')) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="contactEmail" class="form-label fw-medium"><?= e(t('contact.email')) ?></label>
                                    <input type="email" id="contactEmail" name="email" class="form-control" required
                                           value="<?= e($old['email'] ?? '') ?>" placeholder="<?= e(t('contact.email_ph')) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="contactPhone" class="form-label fw-medium"><?= e(t('contact.phone')) ?></label>
                                    <input type="tel" id="contactPhone" name="phone" class="form-control" required
                                           value="<?= e($old['phone'] ?? '') ?>" placeholder="<?= e(t('contact.phone_ph')) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="contactKindy" class="form-label fw-medium"><?= e(t('contact.kindy_name')) ?></label>
                                    <input type="text" id="contactKindy" name="kindergarten" class="form-control" required
                                           value="<?= e($old['kindergarten'] ?? '') ?>" placeholder="<?= e(t('contact.kindy_ph')) ?>">
                                </div>
                                <div class="col-12">
                                    <label for="contactMessage" class="form-label fw-medium"><?= e(t('contact.message')) ?></label>
                                    <textarea id="contactMessage" name="message" class="form-control" rows="4" required
                                              placeholder="<?= e(t('contact.message_ph')) ?>"><?= e($old['message'] ?? '') ?></textarea>
                                </div>
                            </div>

                            <div class="mt-4">
                                <button id="kmContactSubmitBtn" type="submit" class="btn btn-km-primary px-4 fw-semibold">
                                    <?= e(t('contact.submit')) ?>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>
<?php require dirname(__DIR__) . '/app/layout_footer.php'; ?>
