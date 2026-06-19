<?php
/**
 * AER Survey Panel Router — Duplicate Attempts Report
 * ====================================================
 *
 * Admin-only page with filters for IP, Survey ID, Location, Fraud Flags, SGUID.
 *
 * URL: duplicates.php?admin=AQAdmin&filter_ip=...&filter_surveyid=...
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
 *   location: string,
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
        'location'      => trim((string) ($_GET['filter_location'] ?? '')),
        'fraud'         => $fraud,
        'participation' => trim((string) ($_GET['filter_participation'] ?? '')),
    ];
}

/** @param array<string,mixed> $filters */
function duplicateFiltersActive(array $filters): bool
{
    return ($filters['ip'] ?? '') !== ''
        || ($filters['surveyid'] ?? null) !== null
        || ($filters['location'] ?? '') !== ''
        || ($filters['fraud'] ?? '') !== ''
        || ($filters['participation'] ?? '') !== '';
}

try {
    $admin = resolveAdminMode();

    if ($admin['mode'] === null) {
        http_response_code(403);
        $errorMessage = 'Only administrators can access this page.';
        require VIEWS_DIR . '/error.php';
        exit;
    }

    $ip  = getClientIp();
    $geo = GeoLookup::lookup($ip);

    if (!isAdminAccessAllowed($geo['country_code'])) {
        Logger::warning('Duplicate report blocked — country not permitted', [
            'country_code' => $geo['country_code'],
            'ip'           => $ip,
        ]);

        http_response_code(403);
        $errorMessage = 'Admin access is not available from your region.';
        require VIEWS_DIR . '/error.php';
        exit;
    }

    $filters       = parseDuplicateFilters();
    $filtersActive = duplicateFiltersActive($filters);

    $duplicates    = RespondentService::getDuplicateReport($filters, 500);
    $summary       = RespondentService::getDuplicateSummary($filters);
    $surveyOptions = RespondentService::getDuplicateSurveyIds();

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
