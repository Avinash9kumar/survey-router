<?php
/**
 * AER Survey Panel Router — PDO Database Wrapper
 * ================================================
 *
 * Singleton PDO connection with prepared statements only (SQL injection safe).
 * All database access in the application goes through this class.
 *
 * Tables used:
 *   respondents          — one row per unique IP
 *   survey_participation — survey completion history
 *   duplicate_attempts   — blocked retry log
 *   ip_cache             — cached GEO API responses
 */

declare(strict_types=1);

if (!defined('AER_ROUTER')) {
    exit;
}

class Database
{
    /** @var PDO|null Singleton PDO instance — one connection per request */
    private static ?PDO $instance = null;

    /**
     * Get or create the shared PDO MySQL connection.
     *
     * Options:
     *   ERRMODE_EXCEPTION  — throws on SQL errors (caught in router.php)
     *   FETCH_ASSOC        — all rows as associative arrays
     *   EMULATE_PREPARES false — real prepared statements on server
     *
     * @return PDO Active database connection
     */
    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                DB_HOST,
                DB_PORT,
                DB_NAME
            );

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];

            self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
        }

        return self::$instance;
    }

    /**
     * Run a prepared INSERT/UPDATE/DELETE and return affected row count.
     *
     * @param string               $sql    SQL with ? placeholders
     * @param array<int|string,mixed> $params Bound values in order
     * @return int Number of rows affected
     */
    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::getConnection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * Run a prepared SELECT and return the first row or null.
     *
     * @param string               $sql    SQL with ? placeholders
     * @param array<int|string,mixed> $params Bound values
     * @return array<string,mixed>|null Associative row or null if no match
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::getConnection()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Run a prepared SELECT and return all matching rows.
     *
     * @param string               $sql    SQL with ? placeholders
     * @param array<int|string,mixed> $params Bound values
     * @return array<int,array<string,mixed>> List of associative rows
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::getConnection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Run a prepared INSERT and return the auto-increment ID.
     *
     * @param string               $sql    INSERT SQL with ? placeholders
     * @param array<int|string,mixed> $params Bound values
     * @return int Last insert ID (respondents.id, participation.id, etc.)
     */
    public static function insert(string $sql, array $params = []): int
    {
        self::execute($sql, $params);
        return (int) self::getConnection()->lastInsertId();
    }

    /** Start a database transaction (used for duplicate/participation writes). */
    public static function beginTransaction(): void
    {
        self::getConnection()->beginTransaction();
    }

    /** Commit the current transaction. */
    public static function commit(): void
    {
        self::getConnection()->commit();
    }

    /** Roll back the current transaction if one is active. */
    public static function rollback(): void
    {
        if (self::getConnection()->inTransaction()) {
            self::getConnection()->rollBack();
        }
    }
}
