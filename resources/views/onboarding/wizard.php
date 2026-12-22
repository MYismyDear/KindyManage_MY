<div class="card km-card p-4 mb-4">
    <h2 class="h5 mb-2">Welcome to KindyManage MY — Setup Wizard</h2>
    <p class="text-muted small">Complete these steps to get your kindergarten ready for daily operations.</p>
    <div class="row g-3 mt-2">
        <div class="col-md-4">
            <div class="border rounded p-3 h-100">
                <div class="fw-bold mb-1">1. Organization Profile &amp; Branches</div>
                <p class="small text-muted">Configure your logo, operating hours, and branches (<?= count($branches) ?> created).</p>
                <a href="/organization" class="btn btn-sm btn-outline-primary">Configure Profile</a>
            </div>
        </div>
        <div class="col-md-4">
            <div class="border rounded p-3 h-100">
                <div class="fw-bold mb-1">2. Classes &amp; Staff Invitations</div>
                <p class="small text-muted">Create classes (<?= count($classes) ?> active) and invite teachers via secure email tokens.</p>
                <a href="/staff" class="btn btn-sm btn-outline-primary">Invite Staff</a>
            </div>
        </div>
        <div class="col-md-4">
            <div class="border rounded p-3 h-100">
                <div class="fw-bold mb-1">3. Connect Gmail / Outlook</div>
                <p class="small text-muted">Authorize teachers to send bilingual parent updates directly from their connected inbox.</p>
                <a href="/emails" class="btn btn-sm btn-outline-primary">Setup Email</a>
            </div>
        </div>
    </div>
    <form method="post" action="/onboarding/complete" class="mt-4">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-success">Finish Setup &amp; Go to Dashboard</button>
    </form>
</div>
