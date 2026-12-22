<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Helpers\Config;
use App\Helpers\Crypto;
use App\Integrations\GmailApiMailer;
use App\Integrations\GraphApiMailer;
use App\Integrations\OAuthEmailService;
use App\Integrations\SystemSmtpMailer;
use App\Security\AuditLogger;
use App\Security\RateLimiter;
use DomainException;

final class EmailDispatchService
{
    /**
     * Enqueues individual, privacy-safe emails per authorized guardian.
     * Explicit confirmation flag is mandatory; never exposes one parent's email to another.
     *
     * @param list<int> $guardianIds
     * @return list<int> created email_log IDs
     */
    public static function enqueueGuardianEmails(
        int $organizationId,
        int $senderUserId,
        ?int $emailAccountId,
        array $guardianIds,
        string $subject,
        string $bodyHtml,
        string $language = 'en',
        ?string $templateKey = null,
        ?int $studentId = null,
        bool $explicitConfirmed = false
    ): array {
        if (!$explicitConfirmed) {
            throw new DomainException('Explicit user confirmation is required before sending emails.');
        }

        $subject = trim($subject);
        $cleanHtml = self::sanitizeEmailHtml($bodyHtml);
        if ($subject === '' || trim(strip_tags($cleanHtml)) === '') {
            throw new DomainException(t('validation.required'));
        }

        $limit = (array) Config::get('security.rate_limits.email_send', ['max_attempts' => 60, 'decay_seconds' => 3600]);
        if (RateLimiter::tooManyAttempts('email_send', $organizationId . '|' . $senderUserId, (int) $limit['max_attempts'], (int) $limit['decay_seconds'])) {
            throw new DomainException('Hourly email rate limit reached. Please try again later.');
        }

        $provider = 'system_smtp';
        $senderEmail = (string) Config::get('oauth.mail.from_address', 'noreply@kindymanage.local');

        if ($emailAccountId !== null && $emailAccountId > 0) {
            $acc = DB::fetchOne(
                "SELECT * FROM email_accounts WHERE id = :id AND organization_id = :oid AND user_id = :uid AND status = 'connected' LIMIT 1",
                ['id' => $emailAccountId, 'oid' => $organizationId, 'uid' => $senderUserId]
            );
            if ($acc === null) {
                throw new DomainException('Selected email account is not connected or unauthorized.');
            }
            $provider = (string) $acc['provider'];
            $senderEmail = (string) $acc['account_email'];
        } else {
            $emailAccountId = null;
        }

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $guardianIds), static fn (int $id): bool => $id > 0)));
        if (empty($cleanIds)) {
            throw new DomainException('Please select at least one authorized guardian.');
        }

        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $guardians = DB::fetchAll(
            "SELECT id, full_name, primary_email, preferred_language
             FROM guardians WHERE organization_id = ? AND id IN ({$placeholders})",
            array_merge([$organizationId], $cleanIds)
        );
        if (empty($guardians)) {
            throw new DomainException('No authorized guardians found.');
        }

        $now = utc_now();
        $logIds = [];

        DB::transaction(static function () use (
            $guardians, $organizationId, $senderUserId, $emailAccountId, $senderEmail, $studentId,
            $templateKey, $language, $subject, $cleanHtml, $provider, $now, &$logIds
        ): void {
            foreach ($guardians as $g) {
                RateLimiter::hit('email_send', $organizationId . '|' . $senderUserId);

                $personalizedBody = str_replace('{{guardian_name}}', e((string) $g['full_name']), $cleanHtml);
                $personalizedSubject = str_replace('{{guardian_name}}', (string) $g['full_name'], $subject);

                $logId = DB::insert(
                    "INSERT INTO email_logs (organization_id, sender_user_id, email_account_id, sender_email, recipient_email, guardian_id, student_id, template_key, language, subject, provider, delivery_status, created_at)
                     VALUES (:oid, :suid, :eaid, :sem, :rem, :gid, :sid, :tkey, :lang, :subj, :prov, 'queued', :ca)",
                    [
                        'oid' => $organizationId,
                        'suid' => $senderUserId,
                        'eaid' => $emailAccountId,
                        'sem' => $senderEmail,
                        'rem' => (string) $g['primary_email'],
                        'gid' => (int) $g['id'],
                        'sid' => $studentId,
                        'tkey' => $templateKey,
                        'lang' => $language,
                        'subj' => $personalizedSubject,
                        'prov' => $provider,
                        'ca' => $now,
                    ]
                );

                $payload = safe_json([
                    'to_email' => (string) $g['primary_email'],
                    'to_name' => (string) $g['full_name'],
                    'subject' => $personalizedSubject,
                    'body_html' => $personalizedBody,
                ]);

                DB::insert(
                    "INSERT INTO email_jobs (organization_id, email_log_id, payload_enc, attempts, max_attempts, status, next_retry_at, created_at, updated_at)
                     VALUES (:oid, :lid, :payload, 0, 3, 'pending', :nra, :ca, :ua)",
                    [
                        'oid' => $organizationId,
                        'lid' => $logId,
                        'payload' => Crypto::encrypt($payload),
                        'nra' => $now,
                        'ca' => $now,
                        'ua' => $now,
                    ]
                );

                $logIds[] = $logId;
            }
        });

        AuditLogger::log('email.queued', $organizationId, $senderUserId, 'email', null, [
            'provider' => $provider,
            'recipient_count' => count($logIds),
            'template_key' => $templateKey,
        ]);

        return $logIds;
    }

    public static function processPendingJobs(int $batchSize = 20): int
    {
        $now = utc_now();
        $jobs = DB::fetchAll(
            "SELECT ej.*, el.email_account_id, el.sender_email, el.provider
             FROM email_jobs ej
             INNER JOIN email_logs el ON el.id = ej.email_log_id
             WHERE ej.status IN ('pending', 'retry') AND ej.next_retry_at <= :now
             ORDER BY ej.id ASC LIMIT " . max(1, $batchSize),
            ['now' => $now]
        );

        $processed = 0;
        foreach ($jobs as $job) {
            $processed++;
            $jobId = (int) $job['id'];
            $logId = (int) $job['email_log_id'];
            $orgId = (int) $job['organization_id'];
            $attempts = ((int) $job['attempts']) + 1;

            try {
                $payload = json_decode(Crypto::decrypt((string) $job['payload_enc']), true, 512, JSON_THROW_ON_ERROR);
                $toEmail = (string) $payload['to_email'];
                $toName = (string) $payload['to_name'];
                $subject = (string) $payload['subject'];
                $bodyHtml = (string) $payload['body_html'];

                $result = ['status' => 'sent', 'message_id' => ''];

                if ($job['provider'] === 'google' && !empty($job['email_account_id'])) {
                    $token = OAuthEmailService::getValidAccessToken((int) $job['email_account_id'], $orgId);
                    $result = GmailApiMailer::send($token, (string) $job['sender_email'], $toEmail, $subject, $bodyHtml);
                } elseif ($job['provider'] === 'microsoft' && !empty($job['email_account_id'])) {
                    $token = OAuthEmailService::getValidAccessToken((int) $job['email_account_id'], $orgId);
                    $result = GraphApiMailer::send($token, $toEmail, $subject, $bodyHtml);
                } else {
                    $ok = SystemSmtpMailer::send($toEmail, $toName, $subject, $bodyHtml);
                    if (!$ok) {
                        throw new \RuntimeException('System SMTP delivery failed.');
                    }
                }

                $ts = utc_now();
                DB::execute(
                    "UPDATE email_jobs SET status = 'completed', attempts = :att, updated_at = :ua WHERE id = :id",
                    ['att' => $attempts, 'ua' => $ts, 'id' => $jobId]
                );
                DB::execute(
                    'UPDATE email_logs SET delivery_status = :st, provider_message_id = :mid, sent_at = :sa WHERE id = :id',
                    ['st' => $result['status'], 'mid' => $result['message_id'] ?: null, 'sa' => $ts, 'id' => $logId]
                );
            } catch (\Throwable $e) {
                $maxAttempts = (int) $job['max_attempts'];
                $newStatus = $attempts >= $maxAttempts ? 'failed' : 'retry';
                $backoff = (int) pow(2, $attempts) * 60;
                $nextRetry = gmdate('Y-m-d H:i:s', time() + $backoff);

                DB::execute(
                    'UPDATE email_jobs SET status = :st, attempts = :att, next_retry_at = :nra, last_error = :err, updated_at = :ua WHERE id = :id',
                    ['st' => $newStatus, 'att' => $attempts, 'nra' => $nextRetry, 'err' => $e->getMessage(), 'ua' => utc_now(), 'id' => $jobId]
                );

                if ($newStatus === 'failed') {
                    DB::execute(
                        "UPDATE email_logs SET delivery_status = 'failed', error_message = :err WHERE id = :id",
                        ['err' => $e->getMessage(), 'id' => $logId]
                    );
                }
            }
        }

        return $processed;
    }

    public static function sanitizeEmailHtml(string $html): string
    {
        $clean = strip_tags($html, '<p><br><strong><em><ul><ol><li><a><h3><h4><span>');
        // Remove inline event handlers and javascript: URIs
        $clean = (string) preg_replace('/\son\w+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
        $clean = (string) preg_replace('/href\s*=\s*["\']\s*javascript:[^"\']*["\']/i', 'href="#"', $clean);
        return $clean;
    }
}
