<div class="row g-4">
    <div class="col-lg-4">
        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3">Invite / Create Staff Account</h2>
            <form method="post" action="/staff/invite">
                <?= csrf_field() ?>
                <div class="mb-2">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="full_name" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label"><?= e(t('auth.email')) ?></label>
                    <input type="email" name="email" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label">Role</label>
                    <select name="role_slug" class="form-select">
                        <option value="teacher">Teacher</option>
                        <option value="assistant_teacher">Assistant Teacher</option>
                        <option value="finance">Finance Staff</option>
                        <option value="branch_manager">Branch Manager</option>
                        <option value="admin_staff">Administrative Staff</option>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label">Branch</label>
                    <select name="branch_id" class="form-select">
                        <?php foreach ($branches as $b): ?>
                            <option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label">Method</label>
                    <select name="method" class="form-select">
                        <option value="invite">Method B: Email Invitation Link</option>
                        <option value="admin_created">Method A: Pre-create &amp; Send Invite</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Assign Classes (Optional)</label>
                    <select name="class_ids[]" class="form-select" multiple size="3">
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary w-100">Send Invitation</button>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card km-card p-4 mb-4">
            <h2 class="h6 fw-semibold mb-3">Staff Accounts</h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Name</th><th>Role</th><th>Branch</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($u['full_name']) ?></div>
                                <div class="small text-muted"><?= e($u['email']) ?></div>
                            </td>
                            <td><span class="badge bg-secondary"><?= e($u['role_name']) ?></span></td>
                            <td class="small"><?= e($u['branch_name'] ?? '-') ?></td>
                            <td><span class="badge bg-<?= $u['account_status'] === 'active' ? 'success' : 'warning' ?>"><?= e($u['account_status']) ?></span></td>
                            <td>
                                <?php if ($u['role_slug'] !== 'owner'): ?>
                                    <form method="post" action="/staff/<?= (int) $u['id'] ?>/status" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="status" value="<?= $u['account_status'] === 'active' ? 'suspended' : 'active' ?>">
                                        <button type="submit" class="btn btn-xs btn-sm btn-outline-warning">
                                            <?= $u['account_status'] === 'active' ? 'Suspend' : 'Activate' ?>
                                        </button>
                                    </form>
                                    <form method="post" action="/staff/<?= (int) $u['id'] ?>/revoke-sessions" class="d-inline">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Revoke Sessions</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3">Recent Invitations</h2>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead><tr><th>Invitee</th><th>Role</th><th>Status</th><th>Expires</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($invitations as $inv): ?>
                        <tr>
                            <td><?= e($inv['full_name']) ?> (<?= e($inv['email']) ?>)</td>
                            <td><?= e($inv['role_name']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= e($inv['status']) ?></span></td>
                            <td class="small"><?= e(format_date_my((string) $inv['expires_at'])) ?></td>
                            <td>
                                <?php if ($inv['status'] === 'pending'): ?>
                                    <form method="post" action="/staff/invitations/<?= (int) $inv['id'] ?>/revoke">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Revoke</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
