<div class="row g-4">
    <div class="col-lg-5">
        <div class="card km-card p-4 mb-4">
            <h2 class="h6 fw-semibold mb-2"><?= e(t('email.connected_accounts')) ?></h2>
            <p class="text-muted small">Connect your own Gmail or Outlook mailbox via OAuth 2.0 (PKCE). Mailbox passwords are never requested or stored.</p>
            <div class="d-flex gap-2 mb-3">
                <a href="/oauth/google/connect" class="btn btn-sm btn-outline-danger"><i class="bi bi-google me-1"></i><?= e(t('email.connect_gmail')) ?></a>
                <a href="/oauth/microsoft/connect" class="btn btn-sm btn-outline-primary"><i class="bi bi-microsoft me-1"></i><?= e(t('email.connect_outlook')) ?></a>
            </div>
            <?php if (!empty($accounts)): ?>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($accounts as $acc): ?>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <strong><?= e(ucfirst($acc['provider'])) ?>:</strong> <?= e($acc['account_email']) ?>
                                <span class="badge bg-<?= $acc['status'] === 'connected' ? 'success' : 'warning' ?> ms-1"><?= e($acc['status']) ?></span>
                            </div>
                            <?php if ($acc['status'] === 'connected'): ?>
                                <form method="post" action="/oauth/accounts/<?= (int) $acc['id'] ?>/disconnect">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Disconnect</button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-2"><?= e(t('email.ai_assistant')) ?></h2>
            <p class="text-muted small"><?= e(t('email.ai_disclaimer')) ?></p>
            <textarea id="kmAiInstruction" class="form-control form-control-sm mb-2" rows="3" placeholder="e.g. Remind parents politely about Friday Sports Day and bring water bottles"></textarea>
            <button type="button" id="kmGenerateAiDraftBtn" class="btn btn-sm btn-outline-dark w-100">Generate Polite Bilingual Draft</button>
            <div id="kmAiStatus" class="small text-muted mt-2"></div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card km-card p-4 mb-4">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('email.composer')) ?></h2>
            <div class="alert alert-success py-2 small"><?= e(t('email.bulk_privacy_note')) ?></div>
            <form method="post" action="/emails/send">
                <?= csrf_field() ?>
                <div class="row g-2 mb-2">
                    <div class="col-md-6">
                        <label class="form-label small">Send From</label>
                        <select name="email_account_id" class="form-select form-select-sm">
                            <option value="">System Mailer (SMTP)</option>
                            <?php foreach ($accounts as $acc): ?>
                                <?php if ($acc['status'] === 'connected'): ?>
                                    <option value="<?= (int) $acc['id'] ?>"><?= e(ucfirst($acc['provider'])) ?> — <?= e($acc['account_email']) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Bilingual Template</label>
                        <select id="kmTemplateSelect" name="template_key" class="form-select form-select-sm">
                            <option value="">-- Custom Message --</option>
                            <?php foreach ($templates as $tpl): ?>
                                <option value="<?= e($tpl['template_key']) ?>"
                                        data-lang="<?= e($tpl['language']) ?>"
                                        data-subject="<?= e($tpl['subject']) ?>"
                                        data-body="<?= e($tpl['body_html']) ?>">
                                    [<?= e($tpl['language']) ?>] <?= e($tpl['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-md-8">
                        <label class="form-label small">Select Authorized Guardians</label>
                        <select name="guardian_ids[]" class="form-select form-select-sm" multiple size="4" required>
                            <?php foreach ($guardians as $g): ?>
                                <option value="<?= (int) $g['id'] ?>"><?= e($g['full_name']) ?> (<?= e($g['student_name']) ?> — <?= e($g['primary_email']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small"><?= e(t('common.language')) ?></label>
                        <select id="kmEmailLang" name="language" class="form-select form-select-sm">
                            <option value="en">English</option>
                            <option value="zh-CN">简体中文</option>
                        </select>
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small">Subject</label>
                    <input type="text" id="kmEmailSubject" name="subject" class="form-control form-control-sm" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small">Message (HTML / Text)</label>
                    <textarea id="kmEmailBody" name="body_html" class="form-control form-control-sm" rows="5" required></textarea>
                </div>

                <div id="kmEmailPreviewBox" class="alert alert-light border d-none mb-2">
                    <div class="fw-bold small" id="kmPreviewSubject"></div>
                    <div class="small mt-1" id="kmPreviewBody"></div>
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="confirm_send" value="1" id="confirmEmailSend" required>
                    <label class="form-check-label small fw-semibold" for="confirmEmailSend">
                        I have reviewed the recipients, language, and content, and confirm sending.
                    </label>
                </div>

                <div class="d-flex gap-2">
                    <button type="button" id="kmPreviewEmailBtn" class="btn btn-outline-secondary btn-sm"><?= e(t('common.preview')) ?></button>
                    <button type="submit" class="btn btn-primary btn-sm"><?= e(t('email.confirm_send')) ?></button>
                </div>
            </form>
        </div>

        <div class="card km-card p-4">
            <h2 class="h6 fw-semibold mb-3"><?= e(t('email.history')) ?></h2>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead><tr><th>Recipient</th><th>Subject</th><th>Provider</th><th>Status</th><th>Time (MYT)</th></tr></thead>
                    <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="small"><?= e($log['recipient_email']) ?></td>
                            <td class="small"><?= e($log['subject']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= e($log['provider']) ?></span></td>
                            <td><span class="badge bg-<?= in_array($log['delivery_status'], ['sent', 'accepted'], true) ? 'success' : ($log['delivery_status'] === 'failed' ? 'danger' : 'secondary') ?>"><?= e($log['delivery_status']) ?></span></td>
                            <td class="small"><?= e(format_date_my((string) ($log['sent_at'] ?? $log['created_at']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
