<?php

declare(strict_types=1);

namespace App\Database;

use App\Helpers\Config;
use InvalidArgumentException;
use PDO;
use Throwable;

final class DB
{
    private static ?PDO $pdo = null;
    private static string $driver = 'mysql';

    public static function connection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $driver = (string) Config::get('database.driver', 'mysql');
        self::$driver = $driver;

        if ($driver === 'sqlite') {
            $path = (string) Config::get('database.sqlite_path', ':memory:');
            $pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON;');
            self::$pdo = $pdo;
            return self::$pdo;
        }

        $host = (string) Config::get('database.host', 'database');
        $port = (int) Config::get('database.port', 3306);
        $db = (string) Config::get('database.database', 'kindymanage');
        $user = (string) Config::get('database.username', 'kindy_user');
        $pass = (string) Config::get('database.password', '');
        $charset = (string) Config::get('database.charset', 'utf8mb4');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $db, $charset);
        self::$pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00'",
        ]);

        return self::$pdo;
    }

    public static function setConnection(?PDO $pdo, string $driver = 'mysql'): void
    {
        self::$pdo = $pdo;
        self::$driver = $driver;
    }

    public static function driver(): string
    {
        if (self::$pdo === null) {
            self::connection();
        }
        return self::$driver;
    }

    /** @return array<string, mixed>|null */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public static function insert(string $sql, array $params = []): int
    {
        $pdo = self::connection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $pdo->lastInsertId();
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();
        $nested = $pdo->inTransaction();
        if (!$nested) {
            $pdo->beginTransaction();
        }

        try {
            $result = $callback($pdo);
            if (!$nested && $pdo->inTransaction()) {
                $pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if (!$nested && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function allowlistColumn(string $column, array $allowed, string $default): string
    {
        return in_array($column, $allowed, true) ? $column : $default;
    }

    public static function allowlistDirection(string $direction): string
    {
        return strtoupper($direction) === 'ASC' ? 'ASC' : 'DESC';
    }

    public static function assertPositiveInt(mixed $value, string $field = 'id'): int
    {
        $intVal = filter_var($value, FILTER_VALIDATE_INT);
        if ($intVal === false || $intVal <= 0) {
            throw new InvalidArgumentException("Invalid positive integer for {$field}");
        }
        return $intVal;
    }
}
