<?php
/**
 * AER Survey Panel Router — Application Logger
 * ============================================
 *
 * Writes structured logs to logs/app-YYYY-MM-DD.log (one file per day).
 * Automatically creates logs/ directory and .htaccess to block web access.
 * Deletes files older than LOG_RETENTION_DAYS (default 30).
 *
 * Log format:
 *   [2026-06-19 12:00:00] [INFO] Router request {"surveyid":"250604","ip":"1.2.3.4"}
 */

declare(strict_types=1);

if (!defined('AER_ROUTER')) {
    exit;
}

class Logger
{
    /** @var string[] Valid log levels in severity order */
    private const LEVELS = ['DEBUG', 'INFO', 'WARNING', 'ERROR', 'CRITICAL'];

    /** Log diagnostic detail (GEO cache hits, etc.) — use sparingly in production */
    public static function debug(string $message, array $context = []): void
    {
        self::log('DEBUG', $message, $context);
    }

    /** Log normal operations (new respondent, participation recorded, GEO success) */
    public static function info(string $message, array $context = []): void
    {
        self::log('INFO', $message, $context);
    }

    /** Log recoverable issues (duplicate blocked, country blocked, API failure) */
    public static function warning(string $message, array $context = []): void
    {
        self::log('WARNING', $message, $context);
    }

    /** Log errors (cache read/write failure, duplicate record failure) */
    public static function error(string $message, array $context = []): void
    {
        self::log('ERROR', $message, $context);
    }

    /** Log fatal issues (database connection failure, unhandled exceptions) */
    public static function critical(string $message, array $context = []): void
    {
        self::log('CRITICAL', $message, $context);
    }

    /**
     * Write a log line to today's log file.
     *
     * Context array is JSON-encoded and appended for structured searching.
     * Uses file locking (LOCK_EX) for concurrent request safety.
     *
     * @param string               $level   DEBUG|INFO|WARNING|ERROR|CRITICAL
     * @param string               $message Human-readable message
     * @param array<string,mixed>  $context Optional key-value data (surveyid, ip, etc.)
     */
    public static function log(string $level, string $message, array $context = []): void
    {
        $level = strtoupper($level);
        if (!in_array($level, self::LEVELS, true)) {
            $level = 'INFO';
        }

        self::ensureLogDirectory();

        $date      = date('Y-m-d');
        $logFile   = LOG_DIR . '/app-' . $date . '.log';
        $timestamp = date('Y-m-d H:i:s');

        $contextStr = '';
        if ($context !== []) {
            $contextStr = ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $line = "[{$timestamp}] [{$level}] {$message}{$contextStr}" . PHP_EOL;

        file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);

        self::rotateOldLogs();
    }

    /**
     * Create logs/ directory and .htaccess if they do not exist.
     *
     * .htaccess blocks direct HTTP access to log files on Apache/Hostinger.
     */
    private static function ensureLogDirectory(): void
    {
        if (!is_dir(LOG_DIR)) {
            mkdir(LOG_DIR, 0755, true);
        }

        $htaccess = LOG_DIR . '/.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Require all denied\n");
        }
    }

    /**
     * Delete log files older than LOG_RETENTION_DAYS.
     *
     * Runs at most once per hour per request cycle (static throttle)
     * to avoid glob() on every log write.
     */
    private static function rotateOldLogs(): void
    {
        static $lastRotation = 0;
        $now = time();

        if ($now - $lastRotation < 3600) {
            return;
        }
        $lastRotation = $now;

        $retentionDays = LOG_RETENTION_DAYS;
        if ($retentionDays <= 0) {
            return;
        }

        $cutoff = $now - ($retentionDays * 86400);
        $files  = glob(LOG_DIR . '/app-*.log');

        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            if (filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }
}
