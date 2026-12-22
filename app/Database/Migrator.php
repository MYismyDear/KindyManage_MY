<?php

declare(strict_types=1);

namespace App\Database;

use PDO;

final class Migrator
{
    public static function ensureMigrationsTable(): void
    {
        $pdo = DB::connection();
        $driver = DB::driver();
        $idCol = $driver === 'sqlite'
            ? 'INTEGER PRIMARY KEY AUTOINCREMENT'
            : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';

        $pdo->exec("CREATE TABLE IF NOT EXISTS migrations (
            id {$idCol},
            migration VARCHAR(255) NOT NULL UNIQUE,
            batch INT NOT NULL,
            executed_at DATETIME NOT NULL
        )");
    }

    /** @return list<string> */
    public static function migrate(): array
    {
        self::ensureMigrationsTable();
        $pdo = DB::connection();
        $driver = DB::driver();

        $ran = DB::fetchAll('SELECT migration FROM migrations ORDER BY id ASC');
        $ranSet = array_flip(array_column($ran, 'migration'));

        $maxBatchRow = DB::fetchOne('SELECT COALESCE(MAX(batch), 0) AS max_batch FROM migrations');
        $nextBatch = ((int) ($maxBatchRow['max_batch'] ?? 0)) + 1;

        $files = glob(BASE_PATH . '/database/migrations/*.php') ?: [];
        sort($files);

        $executed = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (isset($ranSet[$name])) {
                continue;
            }
            $migration = require $file;
            $up = $migration['up'];
            $up($pdo, $driver);

            DB::insert(
                'INSERT INTO migrations (migration, batch, executed_at) VALUES (:m, :b, :ts)',
                ['m' => $name, 'b' => $nextBatch, 'ts' => utc_now()]
            );
            $executed[] = $name;
        }

        return $executed;
    }

    /** @return list<string> */
    public static function rollback(int $steps = 1): array
    {
        self::ensureMigrationsTable();
        $pdo = DB::connection();
        $driver = DB::driver();

        $batches = DB::fetchAll(
            'SELECT DISTINCT batch FROM migrations ORDER BY batch DESC LIMIT ' . max(1, $steps)
        );
        if (empty($batches)) {
            return [];
        }

        $targetBatches = array_column($batches, 'batch');
        $placeholders = implode(',', array_fill(0, count($targetBatches), '?'));
        $rows = DB::fetchAll(
            "SELECT migration FROM migrations WHERE batch IN ({$placeholders}) ORDER BY id DESC",
            $targetBatches
        );

        $rolledBack = [];
        foreach ($rows as $row) {
            $name = (string) $row['migration'];
            $file = BASE_PATH . '/database/migrations/' . $name;
            if (is_file($file)) {
                $migration = require $file;
                $down = $migration['down'];
                $down($pdo, $driver);
            }
            DB::execute('DELETE FROM migrations WHERE migration = :m', ['m' => $name]);
            $rolledBack[] = $name;
        }

        return $rolledBack;
    }

    /** @return list<array{migration:string,ran:bool}> */
    public static function status(): array
    {
        self::ensureMigrationsTable();
        $ran = array_flip(array_column(DB::fetchAll('SELECT migration FROM migrations'), 'migration'));
        $files = glob(BASE_PATH . '/database/migrations/*.php') ?: [];
        sort($files);

        $list = [];
        foreach ($files as $file) {
            $name = basename($file);
            $list[] = ['migration' => $name, 'ran' => isset($ran[$name])];
        }
        return $list;
    }
}
