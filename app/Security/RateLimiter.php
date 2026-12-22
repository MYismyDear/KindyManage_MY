<?php

declare(strict_types=1);

namespace App\Security;

use App\Database\DB;

final class RateLimiter
{
    public static function tooManyAttempts(string $bucket, string $identifier, int $maxAttempts, int $decaySeconds): bool
    {
        $key = hash('sha256', $bucket . '|' . strtolower(trim($identifier)));
        $cutoff = gmdate('Y-m-d H:i:s', time() - $decaySeconds);

        // Clean expired bucket entries opportunistically
        DB::execute('DELETE FROM auth_throttles WHERE throttle_key = :k AND attempted_at < :cutoff', [
            'k' => $key,
            'cutoff' => $cutoff,
        ]);

        $row = DB::fetchOne(
            'SELECT COUNT(*) AS cnt FROM auth_throttles WHERE throttle_key = :k AND attempted_at >= :cutoff',
            ['k' => $key, 'cutoff' => $cutoff]
        );

        return ((int) ($row['cnt'] ?? 0)) >= $maxAttempts;
    }

    public static function hit(string $bucket, string $identifier): void
    {
        $key = hash('sha256', $bucket . '|' . strtolower(trim($identifier)));
        DB::insert(
            'INSERT INTO auth_throttles (throttle_key, bucket, attempted_at) VALUES (:k, :b, :ts)',
            ['k' => $key, 'b' => $bucket, 'ts' => utc_now()]
        );
    }

    public static function clear(string $bucket, string $identifier): void
    {
        $key = hash('sha256', $bucket . '|' . strtolower(trim($identifier)));
        DB::execute('DELETE FROM auth_throttles WHERE throttle_key = :k', ['k' => $key]);
    }
}
