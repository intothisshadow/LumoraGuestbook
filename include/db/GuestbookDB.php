<?php

declare(strict_types=1);

/**
 * PDO connection singleton and prepared-statement helpers. Every database
 * access in the application goes through this class — no other file opens
 * its own PDO connection.
 *
 * @package LumoraGuestbook
 * @subpackage Database
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.1.0
 */

namespace LumoraGuestbook\Db;

use PDO;
use PDOException;
use RuntimeException;

final class GuestbookDB
{
    private static ?PDO $connection = null;

    /** @var array{host: string, port: int, database: string, username: string, password: string, charset: string}|null */
    private static ?array $config = null;

    private function __construct()
    {
    }

    /**
     * @param array{host: string, port: int, database: string, username: string, password: string, charset: string} $config
     */
    public static function configure(array $config): void
    {
        self::$config = $config;
        self::$connection = null;
    }

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        if (self::$config === null) {
            throw new RuntimeException('GuestbookDB::configure() must be called before connection().');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            self::$config['host'],
            self::$config['port'],
            self::$config['database'],
            self::$config['charset']
        );

        try {
            self::$connection = new PDO($dsn, self::$config['username'], self::$config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            // Never let a raw PDOException (which includes host/credentials
            // in its message) reach a visitor-facing error page.
            throw new RuntimeException('Could not connect to the database.', 0, $e);
        }

        return self::$connection;
    }

    /**
     * Tests a set of connection parameters without affecting the shared
     * singleton connection — used by the installer to validate DB
     * credentials before writing config.php.
     *
     * @param array{host: string, port: int, database: string, username: string, password: string, charset: string} $config
     */
    public static function testConnection(array $config): bool
    {
        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $config['host'],
                $config['port'],
                $config['database'],
                $config['charset']
            );
            new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);

            return true;
        } catch (PDOException) {
            return false;
        }
    }

    /**
     * @param array<int|string, mixed> $params
     * @psalm-taint-sink sql $sql
     */
    public static function query(string $sql, array $params = []): \PDOStatement
    {
        $statement = self::connection()->prepare($sql);
        $statement->execute($params);

        return $statement;
    }

    public static function lastInsertId(): string
    {
        return self::connection()->lastInsertId();
    }

    public static function beginTransaction(): bool
    {
        return self::connection()->beginTransaction();
    }

    public static function commit(): bool
    {
        return self::connection()->commit();
    }

    public static function rollBack(): bool
    {
        return self::connection()->rollBack();
    }
}
