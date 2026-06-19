<?php
/**
 * AER Survey Panel Router — Forsta Return Landing Page
 * =====================================================
 *
 * Receives respondents redirected back from Forsta after survey exit.
 *
 * REQUIRED URL PARAMS:
 *   src=250604           Survey ID (same as router ?surveyid=)
 *   sguid=sg_abc123...   Panel-generated respondent ID from outbound redirect
 *   status=comp|term|quotafull   Survey disposition from Forsta
 *
 * @see includes/RespondentService.php  SGUID lookup
 * @see includes/helpers.php            buildLandingUrl() for Forsta config
 */

declare(strict_types=1);

define('AER_ROUTER', true);

require_once __DIR__ . '/config.php';
require_once INCLUDES_DIR . '/helpers.php';
require_once INCLUDES_DIR . '/Database.php';
require_once INCLUDES_DIR . '/Logger.php';
require_once INCLUDES_DIR . '/RespondentService.php';

try {
    $isPost   = $_SERVER['REQUEST_METHOD'] === 'POST';
    $surveyId = validateSurveyId($isPost ? ($_POST['src'] ?? null) : ($_GET['src'] ?? null));
    $sguid    = validateSguid($isPost ? ($_POST['sguid'] ?? null) : ($_GET['sguid'] ?? null));
    $status   = validateSurveyStatus($isPost ? ($_POST['status'] ?? null) : ($_GET['status'] ?? null));

    if ($surveyId === null || $sguid === null || $status === null) {
        Logger::warning('Invalid landing page request', [
            'method' => $_SERVER['REQUEST_METHOD'],
            'query'  => $_GET,
            'post'   => $isPost ? array_keys($_POST) : [],
        ]);
        http_response_code(400);
        $errorMessage = 'Invalid or missing survey return parameters.';
        require VIEWS_DIR . '/error.php';
        exit;
    }

    $participation = RespondentService::findParticipationBySguid($sguid);
    $isValidSguid  = $participation !== null && (string) $participation['surveyid'] === $surveyId;

    if ($isValidSguid) {
        try {
            RespondentService::recordReturnStatus($sguid, $status);
        } catch (PDOException $e) {
            Logger::warning('Could not record return status — run schema_migration_landing.sql', [
                'sguid' => $sguid,
                'error' => $e->getMessage(),
            ]);
        }

        Logger::info('Valid landing return', [
            'surveyid' => $surveyId,
            'sguid'    => $sguid,
            'status'   => $status,
        ]);
    } else {
        Logger::warning('Fake or mismatched SGUID on landing page', [
            'surveyid'      => $surveyId,
            'sguid'         => $sguid,
            'status'        => $status,
            'found_in_db'   => $participation !== null,
            'stored_survey' => $participation['surveyid'] ?? null,
        ]);
    }

    $sguidLabel        = $isValidSguid ? 'Valid SGUID' : 'Fake SGUID';
    $showIncentiveForm = $isValidSguid && $status === 'comp';
    $emailSubmitted    = $showIncentiveForm && RespondentService::hasIncentiveEmail($sguid);
    $emailError        = null;

    if ($showIncentiveForm && $isPost && !$emailSubmitted) {
        $rawEmail = trim((string) ($_POST['incentive_email'] ?? ''));

        if ($rawEmail === '') {
            $emailError = 'Please enter your email address to receive your incentive.';
        } else {
            $email = validateIncentiveEmail($rawEmail);

            if ($email === null) {
                $emailError = 'Please enter a valid email address.';
            } else {
                try {
                    RespondentService::recordIncentiveEmail($sguid, $email);

                    if (!RespondentService::hasIncentiveEmail($sguid)) {
                        throw new RuntimeException('Incentive email could not be verified after save');
                    }

                    redirect(buildLandingUrl($surveyId, $sguid, $status));
                } catch (PDOException $e) {
                    Logger::error('Database error saving incentive email', [
                        'sguid' => $sguid,
                        'error' => $e->getMessage(),
                    ]);
                    $emailError = 'We were unable to save your email due to a system error. Please try again. If the problem continues, contact surveys@ae-research.com.';
                } catch (RuntimeException $e) {
                    Logger::error('Failed to save incentive email', [
                        'sguid' => $sguid,
                        'error' => $e->getMessage(),
                    ]);
                    $emailError = 'We were unable to save your email. Please try again. If the problem continues, contact surveys@ae-research.com.';
                }
            }
        }
    }

    require VIEWS_DIR . '/landing.php';

} catch (PDOException $e) {
    Logger::critical('Database error on landing page', ['error' => $e->getMessage()]);
    http_response_code(500);

    if (APP_DEBUG) {
        $errorMessage = 'Database error: ' . $e->getMessage();
    } else {
        $errorMessage = 'A system error occurred. Please try again later.';
    }

    require VIEWS_DIR . '/error.php';

} catch (Throwable $e) {
    Logger::critical('Unhandled landing page error', ['error' => $e->getMessage()]);
    http_response_code(500);

    if (APP_DEBUG) {
        $errorMessage = 'Error: ' . $e->getMessage();
    } else {
        $errorMessage = 'A system error occurred. Please try again later.';
    }

    require VIEWS_DIR . '/error.php';
}
