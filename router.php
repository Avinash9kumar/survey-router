<?php
/**
 * AER Survey Panel Router — Main Entry Point
 * ==========================================
 *
 * Single centralized router that replaces LimeSurvey → GetData.php → Redirect.php chain.
 *
 * REQUEST FLOW (normal respondent):
 * ---------------------------------
 * 1. Validate surveyid (numeric only) from ?surveyid=
 * 2. Capture client IP (proxy/Cloudflare aware)
 * 3. GEO lookup via ipwhois.pro (cached in ip_cache table)
 * 4. Find or create respondent record (one row per unique IP)
 * 5. Generate unique SGUID for this click
 * 6. Load per-survey rules from includes/survey_rules.php (code, not DB)
 * 7. Build Forsta redirect URL (passthrough all incoming URL params)
 * 8. Check country allowlist (US default, or explicit list from survey_rules.php)
 * 9. Check duplicate participation (same IP + same surveyid)
 *    → Duplicate: log attempt, redirect to duplicate.html
 *    → New: record participation, redirect to Forsta
 *
 * ADMIN MODE (?admin=AERAdmin or ?admin=AQAdmin):
 * -----------------------------------------------
 * - Only accessible from India IP (ADMIN_ALLOWED_COUNTRIES in config.php)
 * - Debug panel always shown (every visit, including after participation)
 * - AERAdmin redirect button: 1st click → Forsta; 2nd+ click → duplicate.html
 * - AQAdmin: view only, no redirect button
 * - Live respondents: duplicate blocked immediately on URL visit
 *
 * REQUIRED URL PARAM:
 *   surveyid=250604  (numeric Forsta project ID)
 *
 * OPTIONAL URL PARAMS:
 *   admin=AERAdmin|AQAdmin  (debug mode)
 *   Any other params are forwarded to Forsta as-is (token, panelid, etc.)
 *
 * @see includes/helpers.php       Utility functions
 * @see includes/survey_rules.php  Per-survey country lists (edit in code)
 * @see includes/RespondentService.php  DB business logic
 * @see includes/GeoLookup.php     IP geolocation + cache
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
    // -------------------------------------------------------------------------
    // STEP 1: Validate survey ID
    // Must be numeric digits only — rejects missing, empty, or malicious input.
    // -------------------------------------------------------------------------
    $surveyId = validateSurveyId($_GET['surveyid'] ?? null);

    if ($surveyId === null) {
        Logger::warning('Invalid or missing survey ID', ['query' => $_GET]);
        http_response_code(400);
        require VIEWS_DIR . '/error.php';
        exit;
    }

    // Check if ?admin=AERAdmin or ?admin=AQAdmin (timing-safe key comparison)
    $admin   = resolveAdminMode();
    $isAdmin = $admin['mode'] !== null;

    // -------------------------------------------------------------------------
    // STEP 2: Capture IP address
    // Checks Cloudflare, X-Forwarded-For, X-Real-IP, then REMOTE_ADDR.
    // -------------------------------------------------------------------------
    $ip = getClientIp();
    Logger::info('Router request', [
        'surveyid' => $surveyId,
        'ip'       => $ip,
        'admin'    => $admin['mode'],
    ]);

    // -------------------------------------------------------------------------
    // STEP 3: GEO lookup (cached in ip_cache table to reduce API calls)
    // Returns country, city, ISP, VPN/proxy/TOR flags, etc.
    // -------------------------------------------------------------------------
    $geo  = GeoLookup::lookup($ip);
    $meta = getRequestMetadata(); // browser, user-agent, referer, language

    // -------------------------------------------------------------------------
    // STEP 4: Find or create respondent (one DB row per unique IP)
    // Updates GEO/metadata on return visits; sets first_seen / last_seen.
    // -------------------------------------------------------------------------
    $respondent = RespondentService::findOrCreate($ip, $geo, $meta);

    if (empty($respondent['id'])) {
        throw new RuntimeException('Failed to resolve respondent record');
    }

    // Unique respondent identifier passed to Forsta — new value every click
    $sguid = generateSguid();

    // Per-survey config from includes/survey_rules.php (no database)
    $extraParams      = getSurveyExtraParameters($surveyId);
    $allowedCountries = getSurveyAllowedCountries($surveyId);
    $redirectUrl      = buildForstaUrl($surveyId, $sguid, $extraParams);

    // -------------------------------------------------------------------------
    // ADMIN DEBUG MODE
    // Panel always shown. Duplicate enforced only when AERAdmin clicks Redirect.
    // -------------------------------------------------------------------------
    if ($isAdmin) {
        if (!isAdminAccessAllowed($geo['country_code'])) {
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

        // AERAdmin clicked "Redirect To Survey"
        if (
            $admin['mode'] === 'AER'
            && isset($_GET['action'])
            && $_GET['action'] === 'redirect'
        ) {
            if ($isDuplicate) {
                RespondentService::recordDuplicate($respondent, $surveyId);
                redirect('duplicate.html?surveyid=' . rawurlencode($surveyId));
            }

            RespondentService::recordParticipation(
                (int) $respondent['id'],
                $surveyId,
                $sguid,
                $redirectUrl
            );

            redirect($redirectUrl);
        }

        $adminRedirectUrl = buildAdminRedirectActionUrl($surveyId, $admin['key']);

        require VIEWS_DIR . '/admin_debug.php';
        exit;
    }

    // -------------------------------------------------------------------------
    // DUPLICATE CHECK — live respondents only (immediate redirect)
    // -------------------------------------------------------------------------
    if (RespondentService::hasParticipated((int) $respondent['id'], $surveyId)) {
        RespondentService::recordDuplicate($respondent, $surveyId);
        redirect('duplicate.html?surveyid=' . rawurlencode($surveyId));
    }

    // -------------------------------------------------------------------------
    // STEP 5: Country validation (respondents only)
    // No list in survey_rules.php → US only (DEFAULT_ALLOWED_COUNTRIES)
    // List set → only those ISO codes (US blocked unless listed)
    // -------------------------------------------------------------------------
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

    // -------------------------------------------------------------------------
    // STEP 6: Record participation and redirect to Forsta
    // Stores sguid, redirect_url in survey_participation; increments total_surveys.
    // -------------------------------------------------------------------------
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
