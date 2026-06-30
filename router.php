<?php
/**
 * AER Survey Panel Router — Main Entry Point
 * ==========================================
 *
 * REQUEST FLOW (normal respondent):
 * ---------------------------------
 * 1. Loading screen (brief)
 * 2. Validate surveyid, GEO lookup, duplicate + country checks
 * 3. Record participation and redirect to Forsta
 *
 * ADMIN MODE:
 * - AERAdmin / AQAdmin: debug panel (India IP required)
 * - AERAdminNIP: debug panel, any country, retest allowed
 * - AERAdminUS: live respondent flow with GEO treated as US (for testing)
 *
 * @see includes/helpers.php
 * @see includes/RespondentService.php
 */

declare(strict_types=1);

define('AER_ROUTER', true);

require_once __DIR__ . '/config.php';
require_once INCLUDES_DIR . '/helpers.php';
require_once INCLUDES_DIR . '/Database.php';
require_once INCLUDES_DIR . '/Logger.php';
require_once INCLUDES_DIR . '/GeoLookup.php';
require_once INCLUDES_DIR . '/RespondentService.php';
require_once INCLUDES_DIR . '/survey_rules.php';

try {
    $surveyId = validateSurveyId($_GET['surveyid'] ?? null);

    if ($surveyId === null) {
        Logger::warning('Invalid or missing survey ID', ['query' => $_GET]);
        http_response_code(400);
        $errorMessage = 'Invalid or missing survey ID. Please use a numeric surveyid parameter.';
        require VIEWS_DIR . '/error.php';
        exit;
    }

    $admin          = resolveAdminMode();
    $isAdminDebug   = adminIsDebugPanel($admin);

    $ip = getClientIp();
    Logger::info('Router request', [
        'surveyid' => $surveyId,
        'ip'       => $ip,
        'admin'    => $admin['mode'],
        'proceed'  => $_GET['_proceed'] ?? null,
    ]);

    // Live respondents (and AERAdminUS): show loading screen before checks/redirect.
    if (!$isAdminDebug && routerShouldShowLoadingPage()) {
        sendNoCacheHeaders();
        $routerProceedUrl = buildRouterProceedUrl();
        require VIEWS_DIR . '/router_loading.php';
        exit;
    }

    $geo = GeoLookup::lookup($ip);

    if (adminSimulatesUsGeo($admin)) {
        $geo = applyUsGeoOverride($geo);
        Logger::info('Admin US live test — GEO overridden to US', [
            'surveyid' => $surveyId,
            'ip'       => $ip,
        ]);
    }

    $meta = getRequestMetadata();
    $respondent = RespondentService::findOrCreate($ip, $geo, $meta);

    if (empty($respondent['id'])) {
        throw new RuntimeException('Failed to resolve respondent record');
    }

    $extraParams      = getSurveyExtraParameters($surveyId);
    $allowedCountries = getSurveyAllowedCountries($surveyId);

    if ($isAdminDebug) {
        if (!adminSkipsRegionCheck($admin) && !isAdminAccessAllowed($geo['country_code'])) {
            Logger::warning('Admin access blocked — country not permitted', [
                'surveyid'     => $surveyId,
                'country_code' => $geo['country_code'],
                'ip'           => $ip,
            ]);

            http_response_code(403);
            $errorMessage = 'Admin access is not available from your region.';
            require VIEWS_DIR . '/error.php';
            exit;
        }

        $isDuplicate = RespondentService::hasParticipated((int) $respondent['id'], $surveyId);
        $allowRetest = adminSkipsRegionCheck($admin) && !adminSimulatesUsGeo($admin);

        if (
            $admin['mode'] === 'AER'
            && isset($_GET['action'])
            && $_GET['action'] === 'redirect'
        ) {
            $sguid = validateSguid($_GET['sguid'] ?? null);

            if ($sguid === null) {
                Logger::warning('Admin redirect missing or invalid SGUID', [
                    'surveyid' => $surveyId,
                    'sguid'    => $_GET['sguid'] ?? null,
                ]);
                http_response_code(400);
                $errorMessage = 'Invalid or missing SGUID. Please return to the admin page and try again.';
                require VIEWS_DIR . '/error.php';
                exit;
            }

            $redirectUrl = buildForstaUrl($surveyId, $sguid, $extraParams);

            if (!$allowRetest && $isDuplicate) {
                RespondentService::recordDuplicate($respondent, $surveyId);
                redirect(buildDuplicatePageUrl($surveyId, $admin['key']));
            }

            RespondentService::recordParticipation(
                (int) $respondent['id'],
                $surveyId,
                $sguid,
                $redirectUrl,
                $allowRetest
            );

            redirect($redirectUrl);
        }

        $sguid            = generateSguid();
        $redirectUrl      = buildForstaUrl($surveyId, $sguid, $extraParams);
        $adminRedirectUrl = buildAdminRedirectActionUrl($surveyId, $admin['key'], $sguid);

        require VIEWS_DIR . '/admin_debug.php';
        exit;
    }

    $sguid       = generateSguid();
    $redirectUrl = buildForstaUrl($surveyId, $sguid, $extraParams);

    if (RespondentService::hasParticipated((int) $respondent['id'], $surveyId)) {
        RespondentService::recordDuplicate($respondent, $surveyId);
        redirect(buildDuplicatePageUrl($surveyId, $admin['key'] ?? null));
    }

    if (!isCountryAllowed($geo['country_code'], $allowedCountries)) {
        Logger::warning('Country not allowed for survey', [
            'surveyid'     => $surveyId,
            'country_code' => $geo['country_code'],
            'ip'           => $ip,
        ]);

        http_response_code(403);
        $errorMessage = 'This survey is not available in your region.';
        require VIEWS_DIR . '/error.php';
        exit;
    }

    RespondentService::recordParticipation(
        (int) $respondent['id'],
        $surveyId,
        $sguid,
        $redirectUrl
    );

    redirect($redirectUrl);

} catch (PDOException $e) {
    Logger::critical('Database error', ['error' => $e->getMessage()]);
    http_response_code(500);

    if (APP_DEBUG) {
        $errorMessage = 'Database error: ' . $e->getMessage();
    } else {
        $errorMessage = 'A system error occurred. Please try again later.';
    }

    require VIEWS_DIR . '/error.php';

} catch (Throwable $e) {
    Logger::critical('Unhandled error', ['error' => $e->getMessage()]);
    http_response_code(500);

    if (APP_DEBUG) {
        $errorMessage = 'Error: ' . $e->getMessage();
    } else {
        $errorMessage = 'A system error occurred. Please try again later.';
    }

    require VIEWS_DIR . '/error.php';
}
