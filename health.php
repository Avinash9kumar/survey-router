<?php
/**
 * Health check — DB + config diagnostics (admin key required).
 *
 * Usage: health.php?admin=AERAdminNIP
 */

declare(strict_types=1);

define('AER_ROUTER', true);

require_once __DIR__ . '/config.php';
require_once INCLUDES_DIR . '/helpers.php';
require_once INCLUDES_DIR . '/Database.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$admin = resolveAdminMode();
if ($admin['mode'] === null) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Admin key required']);
    exit;
}

$checks = [
    'php_version' => PHP_VERSION,
    'db_host'     => DB_HOST,
    'db_name'     => DB_NAME !== '' ? DB_NAME : '(empty — check .env on server)',
    'db_user_set' => DB_USER !== '',
];

try {
    $row = Database::fetchOne('SELECT COUNT(*) AS c FROM respondents');
    $checks['respondents_table'] = 'ok';
    $checks['respondent_count']  = (int) ($row['c'] ?? 0);

    $row = Database::fetchOne('SELECT COUNT(*) AS c FROM survey_participation');
    $checks['participation_table'] = 'ok';
    $checks['participation_count'] = (int) ($row['c'] ?? 0);

    $row = Database::fetchOne(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME IN (?, ?, ?)',
        [DB_NAME, 'survey_participation', 'status', 'returned_at', 'incentive_email']
    );
    $checks['landing_columns'] = $row !== null ? 'ok' : 'missing — run sql/schema_migration_landing.sql';

    echo json_encode(['ok' => true, 'checks' => $checks], JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'     => false,
        'error'  => $e->getMessage(),
        'checks' => $checks,
    ], JSON_PRETTY_PRINT);
}
