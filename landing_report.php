<?php
/**
 * AER Survey Panel Router — Landing Return Report
 * =================================================
 *
 * Admin-only report for Forsta return landing page activity.
 *
 * URL: landing_report.php?filter_surveyid=...&filter_status=...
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
 * @return array{
 *   ip: string,
 *   surveyid: string|null,
 *   sguid: string,
 *   email: string,
 *   status: string
 * }
 */
function parseLandingFilters(): array
{
    $surveyid = null;
    $rawSurvey = trim((string) ($_GET['filter_surveyid'] ?? ''));

    if ($rawSurvey !== '' && $rawSurvey !== 'all') {
        $surveyid = validateSurveyId($rawSurvey);
        if ($surveyid === null) {
            throw new InvalidArgumentException('Invalid survey ID filter.');
        }
    }

    $email = trim((string) ($_GET['filter_email'] ?? ''));

    $status = trim((string) ($_GET['filter_status'] ?? ''));
    if ($status !== '' && $status !== 'pending') {
        $status = validateSurveyStatus($status) ?? '';
    }

    return [
        'ip'       => trim((string) ($_GET['filter_ip'] ?? '')),
        'surveyid' => $surveyid,
        'sguid'    => trim((string) ($_GET['filter_sguid'] ?? '')),
        'email'    => $email,
        'status'   => $status,
    ];
}

/** @param array<string,mixed> $filters */
function landingFiltersActive(array $filters): bool
{
    return ($filters['ip'] ?? '') !== ''
        || ($filters['surveyid'] ?? null) !== null
        || ($filters['sguid'] ?? '') !== ''
        || ($filters['email'] ?? '') !== ''
        || ($filters['status'] ?? '') !== '';
}

try {
    $reportUser = requireReportAuth();
    requireReportRegionAccess();

    $filters       = parseLandingFilters();
    $filtersActive = landingFiltersActive($filters);

    if (isset($_GET['download']) && (string) $_GET['download'] === '1') {
        RespondentService::exportLandingReport($filters);
    }

    $returns       = RespondentService::getLandingReport($filters, 500);
    $surveyOptions = RespondentService::getLandingSurveyIds();
    $exportUrl     = buildReportExportUrl('landing_report.php', $_GET);

    require VIEWS_DIR . '/landing_report.php';

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $errorMessage = $e->getMessage();
    require VIEWS_DIR . '/error.php';

} catch (PDOException $e) {
    Logger::critical('Landing report database error', ['error' => $e->getMessage()]);
    http_response_code(500);
    $errorMessage = APP_DEBUG
        ? 'Database error: ' . $e->getMessage()
        : 'A system error occurred. Please try again later.';
    require VIEWS_DIR . '/error.php';

} catch (Throwable $e) {
    Logger::critical('Landing report error', ['error' => $e->getMessage()]);
    http_response_code(500);
    $errorMessage = APP_DEBUG
        ? 'Error: ' . $e->getMessage()
        : 'A system error occurred. Please try again later.';
    require VIEWS_DIR . '/error.php';
}
