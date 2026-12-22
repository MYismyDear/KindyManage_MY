<?php

declare(strict_types=1);

namespace App\Integrations;

use RuntimeException;

final class GmailApiMailer
{
    /**
     * Sends an email via Gmail API using OAuth bearer token (gmail.send).
     * @return array{status:string,message_id:string}
     */
    public static function send(string $accessToken, string $fromEmail, string $toEmail, string $subject, string $htmlBody): array
    {
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $boundary = 'km_' . bin2hex(random_bytes(8));

        $mime = implode("\r\n", [
            "From: {$fromEmail}",
            "To: {$toEmail}",
            "Subject: {$encodedSubject}",
            "MIME-Version: 1.0",
            "Content-Type: multipart/alternative; boundary=\"{$boundary}\"",
            "",
            "--{$boundary}",
            "Content-Type: text/plain; charset=UTF-8",
            "Content-Transfer-Encoding: base64",
            "",
            chunk_split(base64_encode(strip_tags($htmlBody))),
            "--{$boundary}",
            "Content-Type: text/html; charset=UTF-8",
            "Content-Transfer-Encoding: base64",
            "",
            chunk_split(base64_encode($htmlBody)),
            "--{$boundary}--",
        ]);

        $raw = rtrim(strtr(base64_encode($mime), '+/', '-_'), '=');
        $res = HttpClient::request(
            'POST',
            'https://gmail.googleapis.com/gmail/v1/users/me/messages/send',
            [
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type' => 'application/json',
            ],
            json_encode(['raw' => $raw], JSON_THROW_ON_ERROR)
        );

        if ($res['status'] >= 400) {
            $errMsg = (string) ($res['json']['error']['message'] ?? $res['body']);
            throw new RuntimeException('Gmail API error (' . $res['status'] . '): ' . $errMsg);
        }

        return [
            'status' => 'sent',
            'message_id' => (string) ($res['json']['id'] ?? ''),
        ];
    }
}
