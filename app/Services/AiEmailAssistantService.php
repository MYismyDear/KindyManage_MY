<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Config;
use App\Integrations\HttpClient;

/**
 * Generates polite Simplified Chinese or English drafts from teacher instructions.
 * Drafts ALWAYS require human review and explicit confirmation before sending.
 */
final class AiEmailAssistantService
{
    /** @return array{subject:string,body_html:string,requires_review:bool,source:string} */
    public static function generateDraft(string $instruction, string $language, string $orgName, string $studentName = '', string $guardianName = ''): array
    {
        $cleanInstr = trim($instruction);
        $lang = $language === 'zh-CN' ? 'zh-CN' : 'en';
        $gName = $guardianName !== '' ? $guardianName : '{{guardian_name}}';
        $sName = $studentName !== '' ? $studentName : ($lang === 'zh-CN' ? '您的孩子' : 'your child');

        $endpoint = (string) Config::get('oauth.ai.endpoint', '');
        $apiKey = (string) Config::get('oauth.ai.api_key', '');
        $model = (string) Config::get('oauth.ai.model', '');

        if ((bool) Config::get('oauth.ai.enabled', true) && $endpoint !== '' && $apiKey !== '' && $cleanInstr !== '') {
            try {
                $prompt = $lang === 'zh-CN'
                    ? "你是马来西亚幼儿园老师，请根据以下说明撰写一封礼貌温馨的简体中文家校电邮（输出JSON：{\"subject\":\"...\",\"body_html\":\"...\"}）。机构：{$orgName}，家长：{$gName}，学生：{$sName}。说明：{$cleanInstr}"
                    : "You are a caring Malaysian preschool teacher. Draft a polite parent email from this instruction (output JSON {\"subject\":\"...\",\"body_html\":\"...\"}). School: {$orgName}, Parent: {$gName}, Student: {$sName}. Instruction: {$cleanInstr}";

                $res = HttpClient::request('POST', $endpoint, [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ], json_encode([
                    'model' => $model ?: 'gpt-4o-mini',
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                    'temperature' => 0.4,
                ], JSON_THROW_ON_ERROR));

                if ($res['status'] < 400 && !empty($res['json']['choices'][0]['message']['content'])) {
                    $content = (string) $res['json']['choices'][0]['message']['content'];
                    $parsed = json_decode($content, true);
                    if (is_array($parsed) && !empty($parsed['subject']) && !empty($parsed['body_html'])) {
                        return [
                            'subject' => (string) $parsed['subject'],
                            'body_html' => EmailDispatchService::sanitizeEmailHtml((string) $parsed['body_html']),
                            'requires_review' => true,
                            'source' => 'ai_api',
                        ];
                    }
                }
            } catch (\Throwable) {
                // Gracefully fall back to deterministic bilingual template assistant
            }
        }

        if ($lang === 'zh-CN') {
            $subject = "来自 {$orgName} 的温馨通知" . ($studentName !== '' ? " - {$studentName}" : '');
            $body = '<p>尊敬的 ' . e($gName) . ' 您好：</p>'
                . '<p>关于 <strong>' . e($sName) . '</strong>，我们想与您分享以下事项：</p>'
                . '<p>' . nl2br(e($cleanInstr !== '' ? $cleanInstr : '孩子今天在园表现良好，积极参与课堂活动。')) . '</p>'
                . '<p>如有任何疑问，欢迎随时回复此邮件或致电园方办公室。</p>'
                . '<p>祝您与家人安康！<br>' . e($orgName) . '</p>';
        } else {
            $subject = "Warm Update from {$orgName}" . ($studentName !== '' ? " - {$studentName}" : '');
            $body = '<p>Dear ' . e($gName) . ',</p>'
                . '<p>We would like to share a quick update regarding <strong>' . e($sName) . '</strong>:</p>'
                . '<p>' . nl2br(e($cleanInstr !== '' ? $cleanInstr : 'Your child had a wonderful day participating in class activities.')) . '</p>'
                . '<p>Please feel free to reply to this email or contact our school office if you have any questions.</p>'
                . '<p>Warm regards,<br>' . e($orgName) . '</p>';
        }

        return [
            'subject' => $subject,
            'body_html' => $body,
            'requires_review' => true,
            'source' => 'bilingual_assistant',
        ];
    }
}
