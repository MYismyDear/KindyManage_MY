<div class="row g-4">
    <div class="col-lg-4">
        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('guardians.add')) ?></h2>
            <form method="post" action="/guardians">
                <?= csrf_field() ?>
                <div class="mb-2">
                    <label class="form-label">Link to Student</label>
                    <select name="student_id" class="form-select" required>
                        <?php foreach ($students as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"><?= e($s['full_name']) ?> (<?= e($s['student_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label">Guardian Full Name</label>
                    <input type="text" name="full_name" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label">Primary Email</label>
                    <input type="email" name="primary_email" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label">Secondary Email (Optional)</label>
                    <input type="email" name="secondary_email" class="form-control">
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label"><?= e(t('org.phone')) ?></label>
                        <input type="text" name="phone" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label"><?= e(t('guardians.relationship')) ?></label>
                        <input type="text" name="relationship" class="form-control" value="Parent" required>
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label">Preferred Communication Language</label>
                    <select name="preferred_language" class="form-select">
                        <option value="en">English</option>
                        <option value="zh-CN">简体中文</option>
                    </select>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="is_emergency_contact" value="1" id="ecCheck">
                    <label class="form-check-label small" for="ecCheck">Emergency Contact</label>
                </div>
                <button type="submit" class="btn btn-primary w-100"><?= e(t('guardians.add')) ?></button>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('guardians.title')) ?></h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Name</th><th>Email / Phone</th><th>Lang</th><th>Portal Status</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($guardians as $g): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($g['full_name']) ?></td>
                            <td class="small"><?= e($g['primary_email']) ?><br><?= e($g['phone']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= e($g['preferred_language']) ?></span></td>
                            <td><span class="badge bg-<?= $g['portal_status'] === 'active' ? 'success' : 'secondary' ?>"><?= e($g['portal_status'] ?? 'Not Invited') ?></span></td>
                            <td>
                                <?php if (empty($g['user_id'])): ?>
                                    <form method="post" action="/guardians/<?= (int) $g['id'] ?>/invite">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(t('guardians.invite')) ?></button>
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
