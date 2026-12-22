<?php

declare(strict_types=1);

namespace App\Security;

use App\Database\DB;
use App\Helpers\Config;
use Throwable;

final class AuditLogger
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'password_confirmation',
        'token',
        'token_hash',
        'access_token',
        'refresh_token',
        'code_verifier',
        'secret',
        'client_secret',
        'authorization',
        'medical_notes',
        'mfa_secret',
    ];

    public static function log(
        string $action,
        ?int $organizationId = null,
        ?int $actorUserId = null,
        ?string $entityType = null,
        ?int $entityId = null,
        array $metadata = []
    ): void {
        $sanitized = self::redact($metadata);
        $ip = self::clientIp();

        try {
            DB::insert(
                'INSERT INTO audit_logs (organization_id, actor_user_id, action, entity_type, entity_id, metadata, ip_address, created_at)
                 VALUES (:org_id, :actor_id, :action, :entity_type, :entity_id, :metadata, :ip, :created_at)',
                [
                    'org_id' => $organizationId,
                    'actor_id' => $actorUserId,
                    'action' => $action,
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                    'metadata' => safe_json($sanitized),
                    'ip' => $ip,
                    'created_at' => utc_now(),
                ]
            );
        } catch (Throwable) {
            // Fall back to security log file if DB is temporarily unavailable
        }

        self::writeFileLog($action, $organizationId, $actorUserId, $entityType, $entityId, $sanitized, $ip);
    }

    /** @param array<string, mixed> $data */
    public static function redact(array $data): array
    {
        $clean = [];
        foreach ($data as $k => $v) {
            $lower = strtolower((string) $k);
            $isSensitive = false;
            foreach (self::SENSITIVE_KEYS as $needle) {
                if (str_contains($lower, $needle)) {
                    $isSensitive = true;
                    break;
                }
            }
            if ($isSensitive) {
                $clean[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $clean[$k] = self::redact($v);
            } else {
                $clean[$k] = $v;
            }
        }
        return $clean;
    }

    private static function clientIp(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
    }

    private static function writeFileLog(
        string $action,
        ?int $orgId,
        ?int $actorId,
        ?string $entityType,
        ?int $entityId,
        array $metadata,
        string $ip
    ): void {
        $logsPath = (string) Config::get('app.logs_path', BASE_PATH . '/storage/logs');
        if (!is_dir($logsPath)) {
            @mkdir($logsPath, 0750, true);
        }
        $line = sprintf(
            "[%s] action=%s org=%s actor=%s entity=%s:%s ip=%s meta=%s\n",
            utc_now(),
            $action,
            $orgId ?? 'null',
            $actorId ?? 'null',
            $entityType ?? '-',
            $entityId ?? '-',
            $ip,
            json_encode($metadata, JSON_UNESCAPED_UNICODE)
        );
        @file_put_contents($logsPath . '/security.log', $line, FILE_APPEND | LOCK_EX);
    }
}
