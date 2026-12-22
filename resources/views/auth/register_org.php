<h2 class="h5 mb-3 text-center"><?= e(t('auth.register_org_title')) ?></h2>
<form method="post" action="/register">
    <?= csrf_field() ?>
    <div class="mb-2">
        <label class="form-label"><?= e(t('org.name')) ?></label>
        <input type="text" name="organization_name" class="form-control" required>
    </div>
    <div class="mb-2">
        <label class="form-label"><?= e(t('org.owner_name')) ?></label>
        <input type="text" name="owner_name" class="form-control" required>
    </div>
    <div class="row g-2 mb-2">
        <div class="col-md-6">
            <label class="form-label"><?= e(t('auth.email')) ?></label>
            <input type="email" name="email" class="form-control" required>
        </div>
        <div class="col-md-6">
            <label class="form-label"><?= e(t('org.phone')) ?></label>
            <input type="text" name="phone" class="form-control" placeholder="+60123456789" required>
        </div>
    </div>
    <div class="row g-2 mb-2">
        <div class="col-md-7">
            <label class="form-label"><?= e(t('org.reg_no')) ?></label>
            <input type="text" name="registration_no" class="form-control" placeholder="SSM / JKM-12345" required>
        </div>
        <div class="col-md-5">
            <label class="form-label"><?= e(t('org.preferred_lang')) ?></label>
            <select name="preferred_language" class="form-select">
                <option value="en"><?= e(t('common.english')) ?></option>
                <option value="zh-CN"><?= e(t('common.chinese')) ?></option>
            </select>
        </div>
    </div>
    <div class="mb-2">
        <label class="form-label"><?= e(t('org.address')) ?></label>
        <textarea name="address" class="form-control" rows="2" required></textarea>
    </div>
    <div class="row g-2 mb-3">
        <div class="col-md-6">
            <label class="form-label"><?= e(t('auth.password')) ?></label>
            <input type="password" name="password" class="form-control" minlength="10" required>
        </div>
        <div class="col-md-6">
            <label class="form-label"><?= e(t('auth.confirm_password')) ?></label>
            <input type="password" name="password_confirmation" class="form-control" minlength="10" required>
        </div>
    </div>
    <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" name="accept_terms" value="1" id="acceptTerms" required>
        <label class="form-check-label small" for="acceptTerms"><?= e(t('org.accept_terms')) ?></label>
    </div>
    <button type="submit" class="btn btn-primary w-100 mb-2"><?= e(t('auth.register_org')) ?></button>
    <div class="text-center small"><a href="/login"><?= e(t('auth.sign_in')) ?></a></div>
</form>
