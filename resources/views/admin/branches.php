<div class="row g-4">
    <div class="col-lg-5">
        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3">Add Branch</h2>
            <form method="post" action="/branches">
                <?= csrf_field() ?>
                <div class="mb-2">
                    <label class="form-label">Branch Name</label>
                    <input type="text" name="name" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label"><?= e(t('org.phone')) ?></label>
                    <input type="text" name="phone" class="form-control">
                </div>
                <div class="mb-3">
                    <label class="form-label"><?= e(t('org.address')) ?></label>
                    <textarea name="address" class="form-control" rows="2" required></textarea>
                </div>
                <button type="submit" class="btn btn-primary"><?= e(t('common.create')) ?></button>
            </form>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('nav.branches')) ?></h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Name</th><th>Phone</th><th>Address</th><th><?= e(t('common.status')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($branches as $b): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($b['name']) ?> <?= $b['is_default'] ? '<span class="badge bg-info">Default</span>' : '' ?></td>
                            <td><?= e($b['phone'] ?? '-') ?></td>
                            <td class="small"><?= e($b['address']) ?></td>
                            <td><span class="badge bg-success"><?= e($b['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
