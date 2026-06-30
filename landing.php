<?php
/**
 * AER Survey Panel Router — Forsta Return Landing Page
 * =====================================================
 *
 * Forsta redirects here with ?src=&sguid=&status= on first hit.
 * Params are saved to the database, then the browser is redirected to
 * landing.php (no query string). The respondent session holds the SGUID.
 *
 * @see includes/RespondentService.php  processLandingReturn()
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
    startLandingSession();
    sendNoCacheHeaders();

    $isPost            = $_SERVER['REQUEST_METHOD'] === 'POST';
    $inboundFromForsta = !$isPost && landingHasInboundQueryParams();
    $landingPageUrl    = buildCleanLandingPath();

    // -------------------------------------------------------------------------
    // First hit from Forsta — validate, save to DB, redirect to clean URL
    // -------------------------------------------------------------------------
    if ($inboundFromForsta) {
        $surveyId = validateSurveyId($_GET['src'] ?? null);
        $sguid    = validateSguid($_GET['sguid'] ?? null);
        $status   = validateSurveyStatus($_GET['status'] ?? null);

        $landingResult = RespondentService::processLandingReturn($sguid, $surveyId, $status);

        if ($landingResult['error'] === 'survey_mismatch') {
            Logger::warning('Landing return URL tampered — survey ID mismatch', [
                'sguid'           => $sguid,
                'requested_src'   => $surveyId,
                'stored_surveyid' => $landingResult['participation']['surveyid'] ?? null,
            ]);
            http_response_code(403);
            $errorMessage = landingParamsTamperedErrorMessage();
            require VIEWS_DIR . '/error.php';
            exit;
        }

        if ($landingResult['error'] === 'status_mismatch') {
            http_response_code(403);
            $errorMessage = landingParamsTamperedErrorMessage();
            require VIEWS_DIR . '/error.php';
            exit;
        }

        if ($landingResult['error'] === 'ip_already_completed') {
            http_response_code(403);
            $errorMessage = landingIpAlreadyCompletedErrorMessage();
            require VIEWS_DIR . '/error.php';
            exit;
        }

        if ($landingResult['error'] === 'ip_already_has_email') {
            http_response_code(403);
            $errorMessage = landingIpEmailAlreadyClaimedErrorMessage();
            require VIEWS_DIR . '/error.php';
            exit;
        }

        if ($landingResult['error'] === 'record_failed') {
            Logger::error('Could not record first landing return', [
                'sguid'    => $sguid,
                'surveyid' => $surveyId,
                'status'   => $status,
            ]);
            http_response_code(500);
            $errorMessage = 'We were unable to record your survey return. Please try again. If the problem continues, contact surveys@ae-research.com.';
            require VIEWS_DIR . '/error.php';
            exit;
        }

        if ($landingResult['valid']) {
            Logger::info('Valid landing return', [
                'surveyid' => $surveyId,
                'sguid'    => $sguid,
                'status'   => $landingResult['status'],
            ]);
        } else {
            Logger::warning('Fake or unknown SGUID on landing page', [
                'surveyid' => $surveyId,
                'sguid'    => $sguid,
                'status'   => $status,
            ]);
        }

        setLandingSessionSguid($sguid);
        redirect($landingPageUrl, 303);
    }

    // -------------------------------------------------------------------------
    // Clean URL or email form POST — resolve respondent from session + DB
    // -------------------------------------------------------------------------
    $sguid = getLandingSessionSguid();

    if ($sguid === null) {
        Logger::warning('Landing page request without session or Forsta params', [
            'method' => $_SERVER['REQUEST_METHOD'],
            'query'  => $_GET,
        ]);
        http_response_code(400);
        $errorMessage = 'Invalid or missing survey return parameters.';
        require VIEWS_DIR . '/error.php';
        exit;
    }

    $display         = RespondentService::getLandingDisplayContext($sguid);
    $isValidSguid    = $display['valid'];
    $surveyId        = (string) $display['surveyid'];
    $status          = (string) $display['status'];
    $participation   = $display['participation'];
    $sguidLabel      = $isValidSguid ? 'Valid SGUID' : 'Fake SGUID';
    $showIncentiveForm = $isValidSguid && $status === 'comp';
    $emailSubmitted    = $showIncentiveForm && RespondentService::hasIncentiveEmail($sguid);
    $emailError        = null;

    if ($showIncentiveForm && $isValidSguid && $participation !== null) {
        $ip = RespondentService::resolveParticipationIp($participation);

        if ($ip !== null && RespondentService::findIpIncentiveEmailForSurvey($ip, $surveyId, $sguid) !== null) {
            http_response_code(403);
            $errorMessage = landingIpEmailAlreadyClaimedErrorMessage();
            require VIEWS_DIR . '/error.php';
            exit;
        }
    }

    if ($showIncentiveForm && $emailSubmitted) {
        if ($isPost) {
            redirect($landingPageUrl, 303);
        }
    } elseif ($showIncentiveForm && $isPost) {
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

                    $savedEmail = RespondentService::getSavedIncentiveEmail($sguid);
                    if ($savedEmail === null || $savedEmail !== strtolower($email)) {
                        throw new RuntimeException('Incentive email could not be verified after save');
                    }

                    redirect($landingPageUrl, 303);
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

                    if ($e->getMessage() === 'ip_email_already_claimed') {
                        $emailError = landingIpEmailAlreadyClaimedErrorMessage();
                    } elseif ($e->getMessage() === 'ip_already_completed') {
                        $emailError = landingIpAlreadyCompletedErrorMessage();
                    } else {
                        $emailError = 'We were unable to save your email. Please try again. If the problem continues, contact surveys@ae-research.com.';
                    }
                }
            }
        }
    }

    if ($showIncentiveForm) {
        $emailSubmitted = RespondentService::hasIncentiveEmail($sguid);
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
