<?php
/**
 * Duplicate participation page — stores visit in session, then shows clean URL.
 */

declare(strict_types=1);

define('AER_ROUTER', true);

require_once __DIR__ . '/config.php';
require_once INCLUDES_DIR . '/helpers.php';
require_once INCLUDES_DIR . '/Logger.php';

try {
    startLandingSession();
    sendNoCacheHeaders();

    $surveyId = validateSurveyId($_GET['surveyid'] ?? null);

    if ($surveyId !== null) {
        Logger::info('Duplicate participation page', ['surveyid' => $surveyId]);
        setDuplicateSession();
        redirect(buildCleanDuplicatePath(), 303);
    }

    if (!hasDuplicateSession()) {
        Logger::warning('Duplicate page accessed without session', ['query' => $_GET]);
        http_response_code(400);
        $errorMessage = 'Invalid or missing survey parameters.';
        require VIEWS_DIR . '/error.php';
        exit;
    }

    require VIEWS_DIR . '/duplicate.php';
} catch (Throwable $e) {
    Logger::critical('Duplicate page error', ['error' => $e->getMessage()]);
    http_response_code(500);
    $errorMessage = APP_DEBUG
        ? 'Error: ' . $e->getMessage()
        : 'A system error occurred. Please try again later.';
    require VIEWS_DIR . '/error.php';
}
