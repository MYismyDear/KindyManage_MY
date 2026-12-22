<h2 class="h5 mb-3 text-center"><?= e(t('auth.reset_password')) ?></h2>
<form method="post" action="/reset-password">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token ?? '') ?>">
    <div class="mb-2">
        <label class="form-label"><?= e(t('auth.password')) ?></label>
        <input type="password" name="password" class="form-control" minlength="10" required>
    </div>
    <div class="mb-3">
        <label class="form-label"><?= e(t('auth.confirm_password')) ?></label>
        <input type="password" name="password_confirmation" class="form-control" minlength="10" required>
    </div>
    <button type="submit" class="btn btn-primary w-100"><?= e(t('auth.reset_password')) ?></button>
</form>
