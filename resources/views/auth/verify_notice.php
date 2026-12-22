<h2 class="h5 mb-2 text-center"><?= e(t('auth.verification_required')) ?></h2>
<p class="small text-muted text-center">We sent a verification link to your registered email address. Please verify your email before unlocking sensitive features.</p>
<form method="post" action="/verify-resend" class="mb-2">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-primary w-100">Resend Verification Email</button>
</form>
<form method="post" action="/logout">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-outline-secondary w-100"><?= e(t('nav.logout')) ?></button>
</form>
