<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $instance = null;

    public static function connect(array $config): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $dbPath = (string) ($config['db_path'] ?? '');
        if ($dbPath === '') {
            throw new RuntimeException('Database path is not configured.');
        }

        $dir = dirname($dbPath);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Failed to create database directory: {$dir}");
        }

        $pdo = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA synchronous = NORMAL;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        $pdo->exec('PRAGMA temp_store = MEMORY;');

        self::$instance = $pdo;

        return $pdo;
    }

    private static int $txDepth = 0;

    public static function reset(): void
    {
        self::$instance = null;
        self::$txDepth = 0;
    }

    /**
     * Execute a callback inside a SQLite BEGIN IMMEDIATE transaction for safe concurrent writes.
     * Tracks depth explicitly because PHP pdo_sqlite does not update PDO::inTransaction()
     * reliably when transactions are started via exec('BEGIN IMMEDIATE').
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    public static function immediateTransaction(PDO $pdo, callable $callback): mixed
    {
        $startedHere = self::$txDepth === 0 && !$pdo->inTransaction();
        if ($startedHere) {
            $pdo->exec('BEGIN IMMEDIATE');
        }
        self::$txDepth++;

        try {
            $result = $callback($pdo);
            self::$txDepth = max(0, self::$txDepth - 1);
            if ($startedHere) {
                $pdo->exec('COMMIT');
            }
            return $result;
        } catch (\Throwable $e) {
            self::$txDepth = max(0, self::$txDepth - 1);
            if ($startedHere) {
                try {
                    $pdo->exec('ROLLBACK');
                } catch (\Throwable) {
                    // SQLite may have already auto-rolled back
                }
            }
            throw $e;
        }
    }
}
