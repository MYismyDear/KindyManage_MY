<h2 class="h5 mb-2 text-center">Accept Invitation</h2>
<p class="small text-muted text-center">
    <?= e($invitation['organization_name']) ?> &mdash; Role: <strong><?= e($invitation['role_name']) ?></strong><br>
    Account: <?= e($invitation['email']) ?>
</p>
<form method="post" action="/invite/accept">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token ?? '') ?>">
    <div class="mb-2">
        <label class="form-label"><?= e(t('common.language')) ?></label>
        <select name="preferred_language" class="form-select">
            <option value="en"><?= e(t('common.english')) ?></option>
            <option value="zh-CN"><?= e(t('common.chinese')) ?></option>
        </select>
    </div>
    <div class="mb-2">
        <label class="form-label"><?= e(t('auth.password')) ?></label>
        <input type="password" name="password" class="form-control" minlength="10" required>
    </div>
    <div class="mb-3">
        <label class="form-label"><?= e(t('auth.confirm_password')) ?></label>
        <input type="password" name="password_confirmation" class="form-control" minlength="10" required>
    </div>
    <button type="submit" class="btn btn-success w-100">Activate Account</button>
</form>
