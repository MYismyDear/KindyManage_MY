<h2 class="h5 mb-3 text-center"><?= e(t('auth.login_title')) ?></h2>
<form method="post" action="/login">
    <?= csrf_field() ?>
    <div class="mb-3">
        <label class="form-label"><?= e(t('auth.email')) ?></label>
        <input type="email" name="email" class="form-control" value="<?= e($prefill_email ?? '') ?>" required autofocus>
    </div>
    <div class="mb-3">
        <label class="form-label"><?= e(t('auth.password')) ?></label>
        <input type="password" name="password" class="form-control" required>
    </div>
    <?php if (!empty($mfa_required)): ?>
        <div class="mb-3">
            <label class="form-label"><?= e(t('auth.mfa_code')) ?></label>
            <input type="text" name="mfa_code" class="form-control" pattern="\d{6}" maxlength="6" required>
            <div class="form-text"><?= e(t('auth.mfa_required')) ?></div>
        </div>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary w-100 mb-3"><?= e(t('auth.sign_in')) ?></button>
</form>
<div class="d-flex justify-content-between small">
    <a href="/forgot-password"><?= e(t('auth.forgot_password')) ?></a>
    <a href="/register"><?= e(t('auth.register_org')) ?></a>
</div>
