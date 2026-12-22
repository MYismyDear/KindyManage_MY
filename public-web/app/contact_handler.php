<?php

declare(strict_types=1);

/**
 * Database-free contact form backend handler.
 * Enforces CSRF, honeypot anti-spam, file-based IP rate limiting, and optional SMTP via PHPMailer.
 *
 * @return array{status:string,type:string,message:string,old:array<string,string>}
 */
function handle_contact_submission(): array
{
    $old = [
        'name' => trim((string) ($_POST['name'] ?? '')),
        'email' => trim((string) ($_POST['email'] ?? '')),
        'phone' => trim((string) ($_POST['phone'] ?? '')),
        'kindergarten' => trim((string) ($_POST['kindergarten'] ?? '')),
        'message' => trim((string) ($_POST['message'] ?? '')),
    ];

    // 1. CSRF check
    if (!verify_csrf(isset($_POST['_csrf_token']) ? (string) $_POST['_csrf_token'] : null)) {
        return ['status' => 'error', 'type' => 'danger', 'message' => t('contact.err_csrf'), 'old' => $old];
    }

    // 2. Honeypot field must remain empty (bots fill hidden fields)
    if (trim((string) ($_POST['website_url'] ?? '')) !== '') {
        // Generic response without confirming detection
        return ['status' => 'error', 'type' => 'danger', 'message' => t('contact.err_send_failed'), 'old' => []];
    }

    // 3. File-based rate limiting (max 5 requests per 15 mins per IP, zero DB required)
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    if (contact_rate_limited($ip, 5, 900)) {
        return ['status' => 'error', 'type' => 'warning', 'message' => t('contact.err_rate'), 'old' => $old];
    }

    // 4. Server-side validation
    $digits = preg_replace('/\D/', '', $old['phone']) ?? '';
    if (
        $old['name'] === '' ||
        !filter_var($old['email'], FILTER_VALIDATE_EMAIL) ||
        strlen($digits) < 8 ||
        $old['kindergarten'] === '' ||
        mb_strlen($old['message']) < 10
    ) {
        return ['status' => 'error', 'type' => 'danger', 'message' => t('contact.err_required'), 'old' => $old];
    }

    // 5. Optional SMTP delivery when configured in environment
    $smtpHost = pub_env('PUBLIC_MAIL_HOST', '');
    $contactTo = pub_env('PUBLIC_CONTACT_TO', '');
    if ($smtpHost === '' || $contactTo === '') {
        return [
            'status' => 'pending_config',
            'type' => 'info',
            'message' => t('contact.err_smtp_unconfigured'),
            'old' => $old,
        ];
    }

    if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
        return ['status' => 'error', 'type' => 'danger', 'message' => t('contact.err_send_failed'), 'old' => $old];
    }

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $smtpHost;
        $mail->Port = (int) pub_env('PUBLIC_MAIL_PORT', '587');
        $user = pub_env('PUBLIC_MAIL_USERNAME', '');
        $pass = pub_env('PUBLIC_MAIL_PASSWORD', '');
        if ($user !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $user;
            $mail->Password = $pass;
        }
        $enc = pub_env('PUBLIC_MAIL_ENCRYPTION', 'tls');
        if ($enc === 'tls') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        } elseif ($enc === 'ssl') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        }
        $mail->CharSet = 'UTF-8';
        $fromAddr = pub_env('PUBLIC_MAIL_FROM_ADDRESS', 'noreply@kindymanage.my');
        $mail->setFrom($fromAddr, 'KindyManage MY Website');
        $mail->addAddress($contactTo);
        $mail->addReplyTo($old['email'], $old['name']);
        $mail->isHTML(false);
        $mail->Subject = '[KindyManage MY Inquiry] ' . $old['kindergarten'];
        $mail->Body = implode("\n", [
            'Name: ' . $old['name'],
            'Email: ' . $old['email'],
            'Phone: ' . $old['phone'],
            'Kindergarten: ' . $old['kindergarten'],
            'Language: ' . current_locale(),
            'Message:',
            $old['message'],
        ]);
        $mail->send();

        return ['status' => 'sent', 'type' => 'success', 'message' => t('contact.sent_success'), 'old' => []];
    } catch (\Throwable $e) {
        $logFile = PUBLIC_BASE_PATH . '/storage/logs/contact_errors.log';
        @file_put_contents($logFile, sprintf("[%s] SMTP_ERROR: %s\n", gmdate('Y-m-d H:i:s'), $e->getMessage()), FILE_APPEND | LOCK_EX);
        return ['status' => 'error', 'type' => 'danger', 'message' => t('contact.err_send_failed'), 'old' => $old];
    }
}

function contact_rate_limited(string $ip, int $maxAttempts, int $windowSeconds): bool
{
    $dir = PUBLIC_BASE_PATH . '/storage/ratelimit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $file = $dir . '/' . hash('sha256', $ip) . '.json';
    $now = time();
    $hits = [];

    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $decoded = $raw !== false ? json_decode($raw, true) : [];
        if (is_array($decoded)) {
            foreach ($decoded as $ts) {
                if (is_int($ts) && ($now - $ts) < $windowSeconds) {
                    $hits[] = $ts;
                }
            }
        }
    }

    if (count($hits) >= $maxAttempts) {
        return true;
    }

    $hits[] = $now;
    @file_put_contents($file, json_encode($hits), LOCK_EX);
    return false;
}
