<?php

declare(strict_types=1);

namespace App\Integrations;

use RuntimeException;

final class GraphApiMailer
{
    /**
     * Sends an email via Microsoft Graph API (/me/sendMail) using delegated Mail.Send scope.
     * @return array{status:string,message_id:string}
     */
    public static function send(string $accessToken, string $toEmail, string $subject, string $htmlBody): array
    {
        $payload = [
            'message' => [
                'subject' => $subject,
                'body' => [
                    'contentType' => 'HTML',
                    'content' => $htmlBody,
                ],
                'toRecipients' => [
                    ['emailAddress' => ['address' => $toEmail]],
                ],
            ],
            'saveToSentItems' => true,
        ];

        $res = HttpClient::request(
            'POST',
            'https://graph.microsoft.com/v1.0/me/sendMail',
            [
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type' => 'application/json',
            ],
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
        );

        if ($res['status'] >= 400) {
            $errMsg = (string) ($res['json']['error']['message'] ?? $res['body']);
            throw new RuntimeException('Microsoft Graph API error (' . $res['status'] . '): ' . $errMsg);
        }

        // Graph sendMail returns 202 Accepted without body when queued for delivery
        return [
            'status' => $res['status'] === 202 ? 'accepted' : 'sent',
            'message_id' => '',
        ];
    }
}
