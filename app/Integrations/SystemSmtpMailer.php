<?php

declare(strict_types=1);

namespace App\Integrations;

use App\Helpers\Config;

/**
 * Transactional system mailer (verification, password reset, invitations).
 * Uses PHPMailer when installed; captures safely in testing/log mode without exposing secrets.
 */
final class SystemSmtpMailer
{
    /** @var list<array{to:string,subject:string,body:string}> */
    public static array $testOutbox = [];

    public static function send(string $toEmail, string $toName, string $subject, string $htmlBody): bool
    {
        $env = (string) Config::get('app.env', 'production');
        $host = (string) Config::get('oauth.mail.host', 'localhost');

        if ($env === 'testing' || $host === 'log') {
            self::$testOutbox[] = ['to' => $toEmail, 'subject' => $subject, 'body' => $htmlBody];
            return true;
        }

        if (class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            try {
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->Host = $host;
                $mail->Port = (int) Config::get('oauth.mail.port', 1025);
                $username = (string) Config::get('oauth.mail.username', '');
                $password = (string) Config::get('oauth.mail.password', '');
                if ($username !== '') {
                    $mail->SMTPAuth = true;
                    $mail->Username = $username;
                    $mail->Password = $password;
                }
                $enc = (string) Config::get('oauth.mail.encryption', '');
                if ($enc === 'tls') {
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                } elseif ($enc === 'ssl') {
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                }
                $mail->CharSet = 'UTF-8';
                $mail->setFrom(
                    (string) Config::get('oauth.mail.from_address', 'noreply@kindymanage.local'),
                    (string) Config::get('oauth.mail.from_name', 'KindyManage MY')
                );
                $mail->addAddress($toEmail, $toName);
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body = $htmlBody;
                $mail->AltBody = strip_tags($htmlBody);
                return $mail->send();
            } catch (\Throwable $e) {
                self::logFallback($toEmail, $subject, 'SMTP_ERROR: ' . $e->getMessage());
                return false;
            }
        }

        self::logFallback($toEmail, $subject, 'PHPMailer not installed; recorded metadata only.');
        return true;
    }

    private static function logFallback(string $toEmail, string $subject, string $note): void
    {
        $logsPath = (string) Config::get('app.logs_path', BASE_PATH . '/storage/logs');
        if (!is_dir($logsPath)) {
            @mkdir($logsPath, 0750, true);
        }
        $line = sprintf("[%s] system_mail to=%s subject=%s note=%s\n", utc_now(), $toEmail, $subject, $note);
        @file_put_contents($logsPath . '/mail.log', $line, FILE_APPEND | LOCK_EX);
    }
}
