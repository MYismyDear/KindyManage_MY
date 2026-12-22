<div class="card km-card p-4 mb-4">
    <form method="get" action="/attendance" class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label">Class</label>
            <select name="class_id" class="form-select">
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === (int) $selectedClassId ? 'selected' : '' ?>>
                        <?= e($c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label"><?= e(t('common.date')) ?></label>
            <input type="date" name="date" class="form-control" value="<?= e($date) ?>">
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-outline-primary w-100"><?= e(t('common.filter')) ?></button>
        </div>
    </form>
</div>

<div class="card km-card p-4">
    <h2 class="h6 fw-semibold mb-3"><?= e(t('attendance.title')) ?> — <?= e($date) ?></h2>
    <?php if (empty($classStudents)): ?>
        <p class="text-muted small mb-0"><?= e(t('common.no_records')) ?></p>
    <?php else: ?>
        <form method="post" action="/attendance">
            <?= csrf_field() ?>
            <input type="hidden" name="class_id" value="<?= (int) $selectedClassId ?>">
            <input type="hidden" name="attendance_date" value="<?= e($date) ?>">
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Student</th><th>Status</th><th><?= e(t('attendance.remarks')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($classStudents as $st): ?>
                        <?php $cur = $existingMap[(int) $st['id']] ?? ['status' => 'present', 'remarks' => '']; ?>
                        <tr>
                            <td class="fw-semibold"><?= e($st['full_name']) ?> <span class="text-muted small">(<?= e($st['student_code']) ?>)</span></td>
                            <td>
                                <select name="status[<?= (int) $st['id'] ?>]" class="form-select form-select-sm">
                                    <option value="present" <?= $cur['status'] === 'present' ? 'selected' : '' ?>><?= e(t('attendance.present')) ?></option>
                                    <option value="absent" <?= $cur['status'] === 'absent' ? 'selected' : '' ?>><?= e(t('attendance.absent')) ?></option>
                                    <option value="late" <?= $cur['status'] === 'late' ? 'selected' : '' ?>><?= e(t('attendance.late')) ?></option>
                                    <option value="excused" <?= $cur['status'] === 'excused' ? 'selected' : '' ?>><?= e(t('attendance.excused')) ?></option>
                                </select>
                            </td>
                            <td><input type="text" name="remarks[<?= (int) $st['id'] ?>]" class="form-control form-control-sm" value="<?= e($cur['remarks'] ?? '') ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
        </form>
    <?php endif; ?>
</div>
