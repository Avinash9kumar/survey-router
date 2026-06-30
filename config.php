<?php
/**
 * AER Survey Panel Router — Configuration Loader
 * ===============================================
 *
 * Loads all settings from .env file in project root.
 * Credentials never hardcoded — safe for Hostinger shared hosting.
 *
 * CONSTANTS DEFINED:
 *   DB_*                  MySQL connection
 *   IPWHOIS_*             GEO API (ipwhois.pro)
 *   FORSTA_BASE_URL       Decipher/Forsta survey base path
 *   LANDING_BASE_URL      Panel return URL base (Forsta exit redirects)
 *   ADMIN_KEY_*           Secret keys for admin debug URLs (AERAdminNIP = AERAdmin, no region block)
 *   DEFAULT_ALLOWED_COUNTRIES  Respondent default when no survey list (US)
 *   ADMIN_ALLOWED_COUNTRIES    Countries that may access admin URLs (IN)
 *
 * Direct access blocked — must be included via router.php (AER_ROUTER constant).
 */

declare(strict_types=1);

if (!defined('AER_ROUTER')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

/**
 * Parse a .env file and populate $_ENV / putenv().
 *
 * Skips blank lines and # comments. Does not overwrite existing $_ENV keys.
 * Strips surrounding quotes from values.
 *
 * @param string $path Absolute path to .env file
 */
function loadEnv(string $path): void
{
    if (!is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (!str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key   = trim($key);
        $value = trim($value, " \t\n\r\0\x0B\"'");

        if ($key !== '' && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }
}

loadEnv(__DIR__ . '/.env');

/**
 * Read an environment variable with type coercion and fallback default.
 *
 * Converts string "true"/"false"/"null" to PHP types.
 *
 * @param string $key     Environment variable name
 * @param mixed  $default Returned when key is missing or empty
 */
function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? getenv($key);
    if ($value === false || $value === '') {
        return $default;
    }

    return match (strtolower((string) $value)) {
        'true', '(true)'  => true,
        'false', '(false)' => false,
        'null', '(null)'  => null,
        default           => $value,
    };
}

// --- Database (MySQL via PDO) ---
define('DB_HOST', (string) env('DB_HOST', 'localhost'));
define('DB_PORT', (int) env('DB_PORT', 3306));
define('DB_NAME', (string) env('DB_NAME', ''));
define('DB_USER', (string) env('DB_USER', ''));
define('DB_PASS', (string) env('DB_PASS', ''));

// --- GEO API: ipwhois.pro (paid plan for VPN/proxy/TOR flags) ---
define('IPWHOIS_API_KEY', (string) env('IPWHOIS_API_KEY', ''));
define('IPWHOIS_API_URL', 'https://ipwhois.pro');
define('GEO_CACHE_TTL_HOURS', (int) env('GEO_CACHE_TTL_HOURS', 24));

// --- Forsta / Decipher survey platform ---
define('FORSTA_BASE_URL', 'https://selfserve.decipherinc.com/survey/selfserve/3668/');

// --- Return landing page (Forsta redirects here after survey) ---
define('LANDING_BASE_URL', (string) env('LANDING_BASE_URL', 'https://dash-bot.net/survey-router'));

// --- Admin debug secret keys (?admin=AERAdmin, ?admin=AERAdminNIP, or ?admin=AQAdmin) ---
define('ADMIN_KEY_AER', (string) env('ADMIN_KEY_AER', 'AERAdmin'));
define('ADMIN_KEY_AER_NIP', (string) env('ADMIN_KEY_AER_NIP', 'AERAdminNIP'));
define('ADMIN_KEY_AER_US', (string) env('ADMIN_KEY_AER_US', 'AERAdminUS'));
define('ADMIN_KEY_AQ', (string) env('ADMIN_KEY_AQ', 'AQAdmin'));

// --- Application settings ---
define('APP_ENV', (string) env('APP_ENV', 'production'));
define('APP_DEBUG', (bool) env('APP_DEBUG', false));
define('LOG_DIR', __DIR__ . '/logs');
define('LOG_RETENTION_DAYS', (int) env('LOG_RETENTION_DAYS', 30));

// Respondents: allowed when survey has no country list in survey_rules.php
define('DEFAULT_ALLOWED_COUNTRIES', (string) env('DEFAULT_ALLOWED_COUNTRIES', 'US'));

// Admin URLs: only these ISO country codes may open ?admin= pages
define('ADMIN_ALLOWED_COUNTRIES', (string) env('ADMIN_ALLOWED_COUNTRIES', 'IN'));

// --- Internal paths ---
define('INCLUDES_DIR', __DIR__ . '/includes');
define('VIEWS_DIR', __DIR__ . '/views');

date_default_timezone_set('UTC');
