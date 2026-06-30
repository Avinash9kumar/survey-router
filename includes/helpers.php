<?php
/**
 * AER Survey Panel Router — Helper Functions
 * ==========================================
 *
 * Shared utilities used by router.php and view templates.
 * Covers: IP detection, validation, Forsta URL building, country rules, admin mode.
 */

declare(strict_types=1);

if (!defined('AER_ROUTER')) {
    exit;
}

/**
 * Detect the real client IP address behind proxies and CDNs.
 *
 * Priority order (first valid IP wins):
 *   1. HTTP_CF_CONNECTING_IP  — Cloudflare
 *   2. HTTP_X_FORWARDED_FOR   — load balancers (uses first IP in chain)
 *   3. HTTP_X_REAL_IP         — nginx reverse proxy
 *   4. REMOTE_ADDR            — direct connection
 *
 * @return string Valid IPv4/IPv6 address, or '0.0.0.0' if none found
 */
function getClientIp(): string
{
    $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_REAL_IP',
        'REMOTE_ADDR',
    ];

    foreach ($headers as $header) {
        if (empty($_SERVER[$header])) {
            continue;
        }

        $value = $_SERVER[$header];

        if ($header === 'HTTP_X_FORWARDED_FOR') {
            $parts = array_map('trim', explode(',', $value));
            $value = $parts[0];
        }

        if (filter_var($value, FILTER_VALIDATE_IP)) {
            return $value;
        }
    }

    return '0.0.0.0';
}

/**
 * Validate and sanitize the survey ID from the URL query string.
 *
 * Rules: must be non-empty and contain digits only (no letters/symbols).
 * Prevents SQL injection and invalid Forsta project IDs.
 *
 * @param  string|null $surveyId Raw value from ?surveyid=
 * @return string|null Valid survey ID string, or null if invalid
 */
function validateSurveyId(?string $surveyId): ?string
{
    if ($surveyId === null || $surveyId === '') {
        return null;
    }

    $surveyId = trim($surveyId);

    if (!ctype_digit($surveyId)) {
        return null;
    }

    return $surveyId;
}

/**
 * Generate a unique respondent identifier (SGUID) for Forsta.
 *
 * Format: sg_{24 hex chars} e.g. sg_684hjdjfjfjfj
 * New value on every router request — stored in survey_participation table.
 *
 * @return string Unique SGUID prefixed with "sg_"
 */
function generateSguid(): string
{
    return 'sg_' . bin2hex(random_bytes(12));
}

/**
 * Valid survey disposition codes returned from Forsta on exit redirects.
 *
 * @return string[]
 */
function getAllowedSurveyStatuses(): array
{
    return ['comp', 'term', 'quotafull'];
}

/**
 * Validate and normalize a survey status from ?status= on the landing page.
 *
 * @param  string|null $status Raw value from Forsta redirect
 * @return string|null Lowercase status code, or null if invalid
 */
function validateSurveyStatus(?string $status): ?string
{
    if ($status === null || $status === '') {
        return null;
    }

    $status = strtolower(trim($status));

    return in_array($status, getAllowedSurveyStatuses(), true) ? $status : null;
}

/**
 * Validate SGUID format from Forsta return URL.
 *
 * Must match panel-generated values: sg_{24 hex chars}
 *
 * @param  string|null $sguid Raw value from ?sguid=
 * @return string|null Sanitized SGUID, or null if invalid
 */
function validateSguid(?string $sguid): ?string
{
    if ($sguid === null || $sguid === '') {
        return null;
    }

    $sguid = trim($sguid);

    if (!preg_match('/^sg_[0-9a-f]{24}$/i', $sguid)) {
        return null;
    }

    return strtolower($sguid);
}

/**
 * User-facing message when landing URL parameters were modified after the first return.
 */
function landingParamsTamperedErrorMessage(): string
{
    return 'This return link appears to have been modified and cannot be processed. '
        . 'If you completed a survey and believe this is an error, please contact surveys@ae-research.com.';
}

/**
 * User-facing message when the same IP already completed the survey.
 */
function landingIpAlreadyCompletedErrorMessage(): string
{
    return 'This survey has already been completed from your network. '
        . 'Each participant may complete this survey only once. '
        . 'If you believe this is an error, please contact surveys@ae-research.com.';
}

/**
 * User-facing message when the same IP already submitted an incentive email.
 */
function landingIpEmailAlreadyClaimedErrorMessage(): string
{
    return 'An incentive email has already been submitted for this survey from your network. '
        . 'Each participant may claim their reward only once. '
        . 'If you believe this is an error, please contact surveys@ae-research.com.';
}

/**
 * Build the panel landing URL Forsta should redirect to after survey exit.
 *
 * URL format:
 *   {LANDING_BASE_URL}/landing.php?src={surveyid}&sguid={sguid}&status={status}
 *
 * Configure this URL in Forsta for complete, terminate, and quota-full exits.
 *
 * @param string $surveyId Numeric Forsta project ID (src)
 * @param string $sguid    Panel-generated respondent ID
 * @param string $status   comp | term | quotafull
 * @param array<string,string> $extra Optional query params (e.g. saved=1)
 */
function buildLandingPagePath(string $surveyId, string $sguid, string $status, array $extra = []): string
{
    $params = array_merge([
        'src'    => $surveyId,
        'sguid'  => $sguid,
        'status' => $status,
    ], $extra);

    return 'landing.php?' . http_build_query($params);
}

function buildLandingUrl(string $surveyId, string $sguid, string $status): string
{
    $base = rtrim(LANDING_BASE_URL, '/');

    return $base . '/' . ltrim(buildLandingPagePath($surveyId, $sguid, $status), '/');
}

/**
 * Public landing page URL shown to respondents (no query parameters).
 */
function buildCleanLandingPath(): string
{
    return 'landing.php';
}

/**
 * Whether the current GET request includes a valid Forsta return query string.
 */
function landingHasInboundQueryParams(): bool
{
    return validateSurveyId($_GET['src'] ?? null) !== null
        && validateSguid($_GET['sguid'] ?? null) !== null
        && validateSurveyStatus($_GET['status'] ?? null) !== null;
}

function startLandingSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'use_strict_mode' => true,
        ]);
    }
}

function setLandingSessionSguid(string $sguid): void
{
    startLandingSession();

    if (!isset($_SESSION['landing_sguid'])) {
        session_regenerate_id(true);
    }

    $_SESSION['landing_sguid'] = $sguid;
}

function getLandingSessionSguid(): ?string
{
    startLandingSession();

    $raw = $_SESSION['landing_sguid'] ?? null;

    return validateSguid(is_string($raw) ? $raw : null);
}

function setDuplicateSession(): void
{
    startLandingSession();

    if (!isset($_SESSION['duplicate_blocked'])) {
        session_regenerate_id(true);
    }

    $_SESSION['duplicate_blocked'] = true;
}

function hasDuplicateSession(): bool
{
    startLandingSession();

    return !empty($_SESSION['duplicate_blocked']);
}

function buildCleanDuplicatePath(): string
{
    return 'duplicate.php';
}

/**
 * Validate an incentive email address from the landing page form.
 *
 * @param  string|null $email Raw value from POST
 * @return string|null Normalized email, or null if invalid
 */
function validateIncentiveEmail(?string $email): ?string
{
    if ($email === null || $email === '') {
        return null;
    }

    $email = trim($email);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }

    return strtolower($email);
}

/**
 * Collect incoming URL query parameters to forward to Forsta unchanged.
 *
 * Forwards ALL params from the router URL except internal router keys:
 *   - surveyid  (used for routing, not sent to Forsta)
 *   - admin     (debug key, not sent to Forsta)
 *   - action    (admin redirect trigger, not sent to Forsta)
 *   - sguid     (admin redirect uses panel-generated ID separately)
 *   - _proceed  (router loading step — not sent to Forsta)
 *
 * Example: router.php?surveyid=250604&token=abc&panelid=99
 *          → Forsta gets list=2&sguid=...&src=250604&token=abc&panelid=99
 *
 * @return array<string, string> Key-value pairs safe for http_build_query()
 */
function getPassthroughQueryParams(): array
{
    $reserved = ['surveyid', 'admin', 'action', 'sguid', '_proceed'];
    $params   = [];

    foreach ($_GET as $key => $value) {
        if (!is_string($key) || in_array(strtolower($key), $reserved, true)) {
            continue;
        }

        if (is_array($value)) {
            continue;
        }

        $params[$key] = (string) $value;
    }

    return $params;
}

/**
 * Build the complete Forsta/Decipher redirect URL for a respondent.
 *
 * URL format:
 *   {FORSTA_BASE_URL}/{surveyid}?list=2&sguid={sguid}&src={surveyid}&{extra}&{passthrough}
 *
 * Parameter order in query string:
 *   1. list=2, sguid, src        — router-controlled (always first)
 *   2. extra_parameters          — static params from survey_rules.php (if set)
 *   3. Passthrough params        — all other incoming URL params (always last)
 *
 * @param string      $surveyId    Numeric Forsta project ID
 * @param string      $sguid       Generated unique respondent ID
 * @param string|null $extraParams Optional static query string from survey_rules.php
 */
function buildForstaUrl(string $surveyId, string $sguid, ?string $extraParams = null): string
{
    $base = rtrim(FORSTA_BASE_URL, '/') . '/' . rawurlencode($surveyId);

    $reserved = ['list', 'sguid', 'src'];

    // Router params always first
    $params = [
        'list'  => '2',
        'sguid' => $sguid,
        'src'   => $surveyId,
    ];

    // Static extra params from survey_rules.php (middle)
    if ($extraParams !== null && $extraParams !== '') {
        $extraParsed = [];
        parse_str(ltrim($extraParams, '?&'), $extraParsed);
        if (is_array($extraParsed)) {
            foreach ($extraParsed as $key => $value) {
                if (
                    is_string($key)
                    && !in_array($key, $reserved, true)
                    && (is_string($value) || is_numeric($value))
                ) {
                    $params[$key] = (string) $value;
                }
            }
        }
    }

    // Incoming URL params always last
    foreach (getPassthroughQueryParams() as $key => $value) {
        if (!in_array($key, $reserved, true)) {
            $params[$key] = $value;
        }
    }

    return $base . '?' . http_build_query($params);
}

/**
 * Build router URL for AERAdmin "Redirect To Survey" button.
 *
 * Goes through router.php?action=redirect so participation is recorded
 * (same IP duplicate rules as live respondents) before sending to Forsta.
 *
 * @param string $surveyId Numeric survey ID
 * @param string $adminKey Raw admin key value (AERAdmin)
 * @param string $sguid    Panel SGUID shown on the debug page (same value sent to Forsta)
 */
function buildAdminRedirectActionUrl(string $surveyId, string $adminKey, string $sguid): string
{
    $query = array_merge(
        getPassthroughQueryParams(),
        [
            'surveyid' => $surveyId,
            'admin'    => $adminKey,
            'action'   => 'redirect',
            'sguid'    => $sguid,
        ]
    );

    return 'router.php?' . http_build_query($query);
}

/**
 * Build duplicate page URL (first hop — params stripped after session save).
 */
function buildDuplicatePageUrl(string $surveyId, ?string $adminKey = null): string
{
    return 'duplicate.php?' . http_build_query(['surveyid' => $surveyId]);
}

/**
 * Detect browser name from HTTP User-Agent string.
 *
 * Checks Edge, Chrome, Firefox, Safari, Opera, IE in order.
 * Used when storing respondent browser field in database.
 *
 * @param  string|null $userAgent HTTP_USER_AGENT header value
 * @return string Browser name or "Unknown" / "Other"
 */
function detectBrowser(?string $userAgent): string
{
    if ($userAgent === null || $userAgent === '') {
        return 'Unknown';
    }

    $patterns = [
        'Edge'    => '/Edg\/([0-9\.]+)/',
        'Chrome'  => '/Chrome\/([0-9\.]+)/',
        'Firefox' => '/Firefox\/([0-9\.]+)/',
        'Safari'  => '/Version\/([0-9\.]+).*Safari/',
        'Opera'   => '/OPR\/([0-9\.]+)/',
        'IE'      => '/MSIE ([0-9\.]+)|Trident.*rv:([0-9\.]+)/',
    ];

    foreach ($patterns as $name => $pattern) {
        if (preg_match($pattern, $userAgent)) {
            return $name;
        }
    }

    return 'Other';
}

/**
 * Collect HTTP request metadata for respondent record storage.
 *
 * @return array{
 *   user_agent: string|null,
 *   referer: string|null,
 *   language: string|null,
 *   browser: string
 * }
 */
function getRequestMetadata(): array
{
    return [
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        'referer'    => $_SERVER['HTTP_REFERER'] ?? null,
        'language'   => $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null,
        'browser'    => detectBrowser($_SERVER['HTTP_USER_AGENT'] ?? null),
    ];
}

/**
 * Detect admin debug mode from ?admin= query parameter.
 *
 * Compares against ADMIN_KEY_* using hash_equals() (timing-safe).
 *
 * @return array{
 *   mode: 'AER'|'AQ'|'US_LIVE'|null,
 *   key: string|null,
 *   skip_region: bool,
 *   simulate_us_geo: bool
 * }
 */
function resolveAdminMode(): array
{
    $admin = $_GET['admin'] ?? null;

    if ($admin === null || $admin === '') {
        return ['mode' => null, 'key' => null, 'skip_region' => false, 'simulate_us_geo' => false];
    }

    if (hash_equals(ADMIN_KEY_AER_US, $admin)) {
        return ['mode' => 'US_LIVE', 'key' => $admin, 'skip_region' => true, 'simulate_us_geo' => true];
    }

    if (hash_equals(ADMIN_KEY_AER_NIP, $admin)) {
        return ['mode' => 'AER', 'key' => $admin, 'skip_region' => true, 'simulate_us_geo' => false];
    }

    if (hash_equals(ADMIN_KEY_AER, $admin)) {
        return ['mode' => 'AER', 'key' => $admin, 'skip_region' => false, 'simulate_us_geo' => false];
    }

    if (hash_equals(ADMIN_KEY_AQ, $admin)) {
        return ['mode' => 'AQ', 'key' => $admin, 'skip_region' => false, 'simulate_us_geo' => false];
    }

    return ['mode' => null, 'key' => null, 'skip_region' => false, 'simulate_us_geo' => false];
}

/** @param array{mode?: string|null, skip_region?: bool} $admin */
function adminSkipsRegionCheck(array $admin): bool
{
    return !empty($admin['skip_region']);
}

/** @param array{mode?: string|null} $admin */
function adminIsDebugPanel(array $admin): bool
{
    return in_array($admin['mode'] ?? null, ['AER', 'AQ'], true);
}

/** @param array{simulate_us_geo?: bool} $admin */
function adminSimulatesUsGeo(array $admin): bool
{
    return !empty($admin['simulate_us_geo']);
}

/**
 * Override GEO fields so live checks run as a US respondent (admin US test mode).
 *
 * @param array<string,mixed> $geo
 * @return array<string,mixed>
 */
function applyUsGeoOverride(array $geo): array
{
    return array_merge($geo, [
        'country_code' => 'US',
        'country'      => 'United States',
    ]);
}

/** Whether the router loading screen should run before live processing. */
function routerShouldShowLoadingPage(): bool
{
    return !isset($_GET['_proceed']) || (string) $_GET['_proceed'] !== '1';
}

/**
 * Rebuild the current router URL with _proceed=1 for the post-loading step.
 */
function buildRouterProceedUrl(): string
{
    $params = [];

    foreach ($_GET as $key => $value) {
        if (!is_string($key) || is_array($value)) {
            continue;
        }

        $params[$key] = $value;
    }

    $params['_proceed'] = '1';

    return 'router.php?' . http_build_query($params);
}

/** Report portal session auth (duplicates + landing reports). */

function startReportSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'use_strict_mode'   => true,
        ]);
    }
}

function validateReportUsername(string $username): ?string
{
    $username = trim($username);

    if ($username === '' || strlen($username) > 64) {
        return null;
    }

    if (!preg_match('/^[a-zA-Z0-9._-]+$/', $username)) {
        return null;
    }

    return $username;
}

function buildReportPassword(string $username): string
{
    return $username . '@11#11';
}

function verifyReportCredentials(string $username, string $password): bool
{
    $username = validateReportUsername($username);
    if ($username === null) {
        return false;
    }

    return hash_equals(buildReportPassword($username), $password);
}

function isReportAuthenticated(): bool
{
    startReportSession();

    return !empty($_SESSION['report_authenticated']) && !empty($_SESSION['report_user']);
}

function reportLogin(string $username): void
{
    startReportSession();
    session_regenerate_id(true);
    $_SESSION['report_authenticated'] = true;
    $_SESSION['report_user']          = $username;
}

function requireReportAuth(): string
{
    startReportSession();

    if (empty($_SESSION['report_authenticated']) || empty($_SESSION['report_user'])) {
        redirect('login.php');
    }

    return (string) $_SESSION['report_user'];
}

function reportLogout(): void
{
    startReportSession();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Ensure report pages are only accessible from allowed admin regions.
 */
function requireReportRegionAccess(): void
{
    $ip  = getClientIp();
    $geo = GeoLookup::lookup($ip);

    if (!isAdminAccessAllowed($geo['country_code'])) {
        Logger::warning('Report access blocked — country not permitted', [
            'country_code' => $geo['country_code'],
            'ip'           => $ip,
        ]);

        http_response_code(403);
        $errorMessage = 'Report access is not available from your region.';
        require VIEWS_DIR . '/error.php';
        exit;
    }
}

/**
 * Escape string for safe HTML output in view templates.
 *
 * @param  string|null $value Raw value to display
 * @return string HTML-escaped string
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Send HTTP redirect header and terminate script execution.
 *
 * @param string $url  Absolute or relative redirect target
 * @param int    $code HTTP status code (default 302 Found)
 */
function redirect(string $url, int $code = 302): never
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Location: ' . $url, true, $code);
    exit;
}

/**
 * Prevent browsers from caching landing/form pages (avoids stale POST on back button).
 */
function sendNoCacheHeaders(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

/**
 * Check whether a survey has an explicit country allowlist configured.
 *
 * @param  string|null $allowedCountries Comma-separated ISO codes from survey_rules.php
 * @return bool True if a non-empty country list is set
 */
function hasCountryRestriction(?string $allowedCountries): bool
{
    return $allowedCountries !== null && trim($allowedCountries) !== '';
}

/**
 * Parse comma-separated ISO 3166 country codes into uppercase array.
 *
 * Example: "gb, de, es" → ["GB", "DE", "ES"]
 *
 * @param  string|null $countries Comma-separated country codes
 * @return string[] Uppercase trimmed codes (empty array if input null/empty)
 */
function parseCountryList(?string $countries): array
{
    if ($countries === null || trim($countries) === '') {
        return [];
    }

    return array_values(array_filter(array_map(
        static fn(string $c): string => strtoupper(trim($c)),
        explode(',', $countries)
    )));
}

/**
 * Determine if a respondent's country may access a survey.
 *
 * Logic:
 *   - Unknown/empty country code → blocked
 *   - Survey HAS allowed_countries in survey_rules.php → only listed codes pass
 *   - Survey has NO list (null) → only DEFAULT_ALLOWED_COUNTRIES (US by default)
 *
 * @param  string|null $countryCode      ISO code from GEO lookup (e.g. "US", "IN")
 * @param  string|null $allowedCountries From getSurveyAllowedCountries() or null
 */
function isCountryAllowed(?string $countryCode, ?string $allowedCountries): bool
{
    if ($countryCode === null || trim($countryCode) === '') {
        return false;
    }

    $code = strtoupper(trim($countryCode));

    if (hasCountryRestriction($allowedCountries)) {
        return in_array($code, parseCountryList($allowedCountries), true);
    }

    return in_array($code, parseCountryList(DEFAULT_ALLOWED_COUNTRIES), true);
}

/**
 * Determine if a country may access admin debug URLs (?admin=AERAdmin|AQAdmin).
 *
 * Controlled by ADMIN_ALLOWED_COUNTRIES in config.php (India "IN" by default).
 * Separate from respondent country rules — admin is India-only, respondents US-only by default.
 *
 * @param  string|null $countryCode ISO code from GEO lookup
 */
function isAdminAccessAllowed(?string $countryCode): bool
{
    if ($countryCode === null || trim($countryCode) === '') {
        return false;
    }

    $code = strtoupper(trim($countryCode));

    return in_array($code, parseCountryList(ADMIN_ALLOWED_COUNTRIES), true);
}

/**
 * Format a database cell for spreadsheet export.
 */
function formatExportCell(mixed $value): string
{
    if ($value === null) {
        return '';
    }

    if (is_bool($value)) {
        return $value ? 'Yes' : 'No';
    }

    return trim((string) $value);
}

/**
 * Stream a UTF-8 CSV download (opens cleanly in Excel).
 *
 * @param  array<string,string>     $columns  db_key => column header
 * @param  array<int,array<string,mixed>> $rows
 */
function streamCsvDownload(string $filename, array $columns, array $rows): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');
    if ($out === false) {
        throw new RuntimeException('Unable to open export stream.');
    }

    fputcsv($out, array_values($columns));

    foreach ($rows as $row) {
        $line = [];
        foreach (array_keys($columns) as $key) {
            $line[] = formatExportCell($row[$key] ?? '');
        }
        fputcsv($out, $line);
    }

    fclose($out);
    exit;
}

/**
 * Build export URL preserving current report filters.
 *
 * @param  array<string,mixed> $queryParams
 */
function buildReportExportUrl(string $script, array $queryParams): string
{
    $params             = $queryParams;
    $params['download'] = '1';
    unset($params['admin']);

    return $script . '?' . http_build_query($params);
}
