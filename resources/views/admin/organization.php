<div class="card km-card p-4">
    <h2 class="h6 fw-semibold mb-3"><?= e(t('nav.organization')) ?></h2>
    <?php if (!empty($org['logo_path'])): ?>
        <div class="mb-3">
            <img src="/files?type=org_logo&id=<?= (int) $org['id'] ?>" alt="Logo" style="max-height:70px;" class="rounded border p-1">
        </div>
    <?php endif; ?>
    <form method="post" action="/organization" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label"><?= e(t('org.name')) ?></label>
                <input type="text" name="name" class="form-control" value="<?= e($org['name']) ?>" required>
            </div>
            <div class="col-md-6">
                <label class="form-label"><?= e(t('org.reg_no')) ?></label>
                <input type="text" class="form-control" value="<?= e($org['registration_no']) ?>" disabled>
            </div>
            <div class="col-md-4">
                <label class="form-label"><?= e(t('auth.email')) ?></label>
                <input type="email" name="email" class="form-control" value="<?= e($org['email']) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label"><?= e(t('org.phone')) ?></label>
                <input type="text" name="phone" class="form-control" value="<?= e($org['phone']) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label"><?= e(t('org.preferred_lang')) ?></label>
                <select name="default_language" class="form-select">
                    <option value="en" <?= $org['default_language'] === 'en' ? 'selected' : '' ?>>English</option>
                    <option value="zh-CN" <?= $org['default_language'] === 'zh-CN' ? 'selected' : '' ?>>简体中文</option>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Timezone</label>
                <input type="text" name="timezone" class="form-control" value="<?= e($org['timezone']) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Organization Logo (PNG/JPG/WEBP, max 5MB)</label>
                <input type="file" name="logo" class="form-control" accept="image/png,image/jpeg,image/webp">
            </div>
            <div class="col-12">
                <label class="form-label"><?= e(t('org.address')) ?></label>
                <textarea name="address" class="form-control" rows="2" required><?= e($org['address']) ?></textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label">Operating Hours (JSON / Notes)</label>
                <textarea name="operating_hours" class="form-control" rows="2"><?= e($org['operating_hours'] ?? '') ?></textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label">School Calendar Notes</label>
                <textarea name="school_calendar" class="form-control" rows="2"><?= e($org['school_calendar'] ?? '') ?></textarea>
            </div>
        </div>
        <button type="submit" class="btn btn-primary mt-3"><?= e(t('common.save')) ?></button>
    </form>
</div>
