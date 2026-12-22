<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Database\DB;
use App\Services\EmailDispatchService;
use App\Services\FinanceService;

final class EmailQueueWorker
{
    public static function runLoop(bool $once = false): int
    {
        $lastOverdueCheck = 0;

        do {
            try {
                // Touch heartbeat file for Docker worker healthcheck
                @file_put_contents('/tmp/worker.heartbeat', (string) time());

                $processed = EmailDispatchService::processPendingJobs(25);

                // Run scheduled overdue fee check once per hour
                if (time() - $lastOverdueCheck >= 3600) {
                    FinanceService::markOverdueFees(null);
                    $lastOverdueCheck = time();
                }

                if ($once) {
                    echo "[worker] Processed {$processed} email job(s).\n";
                    return 0;
                }

                sleep($processed > 0 ? 2 : 5);
            } catch (\Throwable $e) {
                fwrite(STDERR, '[worker] Error: ' . $e->getMessage() . "\n");
                if ($once) {
                    return 1;
                }
                sleep(5);
            }
        } while (!$once);

        return 0;
    }
}
