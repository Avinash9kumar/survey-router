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
 * Collect incoming URL query parameters to forward to Forsta unchanged.
 *
 * Forwards ALL params from the router URL except internal router keys:
 *   - surveyid  (used for routing, not sent to Forsta)
 *   - admin     (debug key, not sent to Forsta)
 *   - action    (admin redirect trigger, not sent to Forsta)
 *
 * Example: router.php?surveyid=250604&token=abc&panelid=99
 *          → Forsta gets list=2&sguid=...&src=250604&token=abc&panelid=99
 *
 * @return array<string, string> Key-value pairs safe for http_build_query()
 */
function getPassthroughQueryParams(): array
{
    $reserved = ['surveyid', 'admin', 'action'];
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
 */
function buildAdminRedirectActionUrl(string $surveyId, string $adminKey): string
{
    $query = array_merge(
        getPassthroughQueryParams(),
        [
            'surveyid' => $surveyId,
            'admin'    => $adminKey,
            'action'   => 'redirect',
        ]
    );

    return 'router.php?' . http_build_query($query);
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
 * Compares against ADMIN_KEY_AER and ADMIN_KEY_AQ using hash_equals()
 * (timing-safe — prevents key guessing via response time).
 *
 * @return array{mode: string|null, key: string|null}
 *         mode: 'AER' | 'AQ' | null
 *         key:  raw admin param value or null
 */
function resolveAdminMode(): array
{
    $admin = $_GET['admin'] ?? null;

    if ($admin === null || $admin === '') {
        return ['mode' => null, 'key' => null];
    }

    if (hash_equals(ADMIN_KEY_AER, $admin)) {
        return ['mode' => 'AER', 'key' => $admin];
    }

    if (hash_equals(ADMIN_KEY_AQ, $admin)) {
        return ['mode' => 'AQ', 'key' => $admin];
    }

    return ['mode' => null, 'key' => null];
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
    header('Location: ' . $url, true, $code);
    exit;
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
