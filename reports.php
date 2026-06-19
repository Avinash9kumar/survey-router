<?php
/**
 * AER Survey Panel Router — Report Portal Home
 */

declare(strict_types=1);

define('AER_ROUTER', true);

require_once __DIR__ . '/config.php';
require_once INCLUDES_DIR . '/helpers.php';
require_once INCLUDES_DIR . '/Logger.php';
require_once INCLUDES_DIR . '/GeoLookup.php';

try {
    $reportUser = requireReportAuth();
    requireReportRegionAccess();

    require VIEWS_DIR . '/reports_home.php';

} catch (Throwable $e) {
    Logger::critical('Reports home error', ['error' => $e->getMessage()]);
    http_response_code(500);
    $errorMessage = APP_DEBUG
        ? 'Error: ' . $e->getMessage()
        : 'A system error occurred. Please try again later.';
    require VIEWS_DIR . '/error.php';
}
