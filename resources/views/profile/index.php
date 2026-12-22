<div class="row g-4">
    <div class="col-lg-6">
        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('nav.profile')) ?></h2>
            <form method="post" action="/profile">
                <?= csrf_field() ?>
                <div class="mb-2">
                    <label class="form-label"><?= e(t('students.full_name')) ?></label>
                    <input type="text" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required>
                </div>
                <div class="mb-2">
                    <label class="form-label"><?= e(t('auth.email')) ?></label>
                    <input type="email" class="form-control" value="<?= e($user['email']) ?>" disabled>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-md-6">
                        <label class="form-label"><?= e(t('org.phone')) ?></label>
                        <input type="text" name="phone" class="form-control" value="<?= e($user['phone'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><?= e(t('common.language')) ?></label>
                        <select name="preferred_language" class="form-select">
                            <option value="en" <?= $user['preferred_language'] === 'en' ? 'selected' : '' ?>>English</option>
                            <option value="zh-CN" <?= $user['preferred_language'] === 'zh-CN' ? 'selected' : '' ?>>简体中文</option>
                        </select>
                    </div>
                </div>
                <hr>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">New Password (Optional)</label>
                        <input type="password" name="new_password" class="form-control" minlength="10">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><?= e(t('auth.confirm_password')) ?></label>
                        <input type="password" name="new_password_confirmation" class="form-control" minlength="10">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
            </form>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card km-card p-4 mb-4">
            <h2 class="h6 fw-semibold mb-2">Two-Factor Authentication (TOTP MFA)</h2>
            <?php if ($mfaEnabled): ?>
                <p class="text-success small">MFA is currently <strong>ENABLED</strong> on your account.</p>
                <form method="post" action="/profile/mfa/disable" data-confirm="Disable two-factor authentication?">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-danger btn-sm">Disable MFA</button>
                </form>
            <?php elseif (!empty($mfaPendingSecret)): ?>
                <p class="small">Add this Base32 secret to Google Authenticator / Microsoft Authenticator, then enter a 6-digit code:</p>
                <div class="alert alert-secondary font-monospace small"><?= e($mfaPendingSecret) ?></div>
                <form method="post" action="/profile/mfa/verify" class="d-flex gap-2">
                    <?= csrf_field() ?>
                    <input type="text" name="code" class="form-control" placeholder="123456" pattern="\d{6}" maxlength="6" required>
                    <button type="submit" class="btn btn-success">Verify &amp; Enable</button>
                </form>
            <?php else: ?>
                <p class="text-muted small">Protect your account with time-based one-time passwords (RFC 6238).</p>
                <form method="post" action="/profile/mfa/setup">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-primary btn-sm">Enable MFA</button>
                </form>
            <?php endif; ?>
        </div>

        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-2">Malaysia PDPA Data Rights</h2>
            <p class="text-muted small">Download a copy of your authorized account and linked student profile data.</p>
            <a href="/profile/pdpa-export" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1"></i>Export My Data (JSON)</a>
        </div>
    </div>
</div>
