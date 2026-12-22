<h2 class="h5 mb-3 text-center"><?= e(t('auth.forgot_password')) ?></h2>
<form method="post" action="/forgot-password">
    <?= csrf_field() ?>
    <div class="mb-3">
        <label class="form-label"><?= e(t('auth.email')) ?></label>
        <input type="email" name="email" class="form-control" required>
    </div>
    <button type="submit" class="btn btn-primary w-100 mb-2"><?= e(t('auth.send_reset_link')) ?></button>
    <div class="text-center small"><a href="/login"><?= e(t('auth.sign_in')) ?></a></div>
</form>
