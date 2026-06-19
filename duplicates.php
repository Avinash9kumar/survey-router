<?php
/**
 * AER Survey Panel Router — Duplicate Attempts Report
 * ====================================================
 *
 * Admin-only page with filters for Survey ID, IP, Fraud Flags, SGUID.
 *
 * URL: duplicates.php?filter_ip=...&filter_surveyid=...
 */

declare(strict_types=1);

define('AER_ROUTER', true);

require_once __DIR__ . '/config.php';
require_once INCLUDES_DIR . '/helpers.php';
require_once INCLUDES_DIR . '/Database.php';
require_once INCLUDES_DIR . '/Logger.php';
require_once INCLUDES_DIR . '/GeoLookup.php';
require_once INCLUDES_DIR . '/RespondentService.php';

/**
 * Parse duplicate report filter values from query string.
 *
 * @return array{
 *   ip: string,
 *   surveyid: string|null,
 *   fraud: string,
 *   participation: string
 * }
 */
function parseDuplicateFilters(): array
{
    $surveyid = null;
    $rawSurvey = trim((string) ($_GET['filter_surveyid'] ?? ''));

    if ($rawSurvey !== '' && $rawSurvey !== 'all') {
        $surveyid = validateSurveyId($rawSurvey);
        if ($surveyid === null) {
            throw new InvalidArgumentException('Invalid survey ID filter.');
        }
    }

    $fraud = (string) ($_GET['filter_fraud'] ?? '');
    if (!in_array($fraud, ['', 'vpn', 'proxy', 'tor', 'any'], true)) {
        $fraud = '';
    }

    return [
        'ip'            => trim((string) ($_GET['filter_ip'] ?? '')),
        'surveyid'      => $surveyid,
        'fraud'         => $fraud,
        'participation' => trim((string) ($_GET['filter_participation'] ?? '')),
    ];
}

/** @param array<string,mixed> $filters */
function duplicateFiltersActive(array $filters): bool
{
    return ($filters['ip'] ?? '') !== ''
        || ($filters['surveyid'] ?? null) !== null
        || ($filters['fraud'] ?? '') !== ''
        || ($filters['participation'] ?? '') !== '';
}

try {
    $reportUser = requireReportAuth();
    requireReportRegionAccess();

    $filters       = parseDuplicateFilters();
    $filtersActive = duplicateFiltersActive($filters);

    if (isset($_GET['download']) && (string) $_GET['download'] === '1') {
        RespondentService::exportDuplicateReport($filters);
    }

    $duplicates    = RespondentService::getDuplicateReport($filters, 500);
    $surveyOptions = RespondentService::getDuplicateSurveyIds();
    $exportUrl     = buildReportExportUrl('duplicates.php', $_GET);

    require VIEWS_DIR . '/duplicates_report.php';

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $errorMessage = $e->getMessage();
    require VIEWS_DIR . '/error.php';

} catch (PDOException $e) {
    Logger::critical('Duplicate report database error', ['error' => $e->getMessage()]);
    http_response_code(500);
    $errorMessage = APP_DEBUG
        ? 'Database error: ' . $e->getMessage()
        : 'A system error occurred. Please try again later.';
    require VIEWS_DIR . '/error.php';

} catch (Throwable $e) {
    Logger::critical('Duplicate report error', ['error' => $e->getMessage()]);
    http_response_code(500);
    $errorMessage = APP_DEBUG
        ? 'Error: ' . $e->getMessage()
        : 'A system error occurred. Please try again later.';
    require VIEWS_DIR . '/error.php';
}
