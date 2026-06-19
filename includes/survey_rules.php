<?php
/**
 * AER Survey Panel Router — Per-Survey Rules (Code Configuration)
 * ================================================================
 *
 * Edit this file to configure country restrictions and static URL params.
 * NO DATABASE TABLE — all changes require editing code and re-uploading.
 *
 * HOW COUNTRY RULES WORK:
 * -----------------------
 * Survey NOT listed below:
 *   → Only DEFAULT_ALLOWED_COUNTRIES allowed (US) — see config.php
 *
 * Survey listed with allowed_countries:
 *   → ONLY those ISO codes may enter (US blocked unless "US" is in the list)
 *
 * Example EU-only survey blocking US:
 *   '250604' => ['allowed_countries' => 'GB,DE,ES,IT,GR,PL,RO,DK,NO,SE,FI'],
 *
 * HOW URL PARAMS WORK:
 * --------------------
 * All params on the incoming router URL are auto-forwarded to Forsta.
 * extra_parameters adds static params for a survey (optional).
 * Router always sets: list=2, sguid={generated}, src={surveyid}
 *
 * MULTIPLE STATIC PARAMS — separate with & (same as a URL query string):
 *   'extra_parameters' => 'Month=Month=June26&decLang=german_ch&wave=1'
 *
 * MIX STATIC + DYNAMIC:
 *   Static  → extra_parameters in this file
 *   Dynamic → add to router URL (e.g. router.php?surveyid=250604&varc1=abc)
 *   Dynamic params appear after static ones on the Forsta URL
 */

declare(strict_types=1);

if (!defined('AER_ROUTER')) {
    exit;
}

/**
 * Master map of all per-survey configuration.
 *
 * Add one entry per survey ID that needs custom rules.
 * Surveys not in this array use system defaults (US-only for respondents).
 *
 * @return array<string, array{
 *   allowed_countries?: ?string,
 *   extra_parameters?: ?string
 * }>
 */
function getSurveyRulesMap(): array
{
    return [
        // Single param:
        //   'extra_parameters' => 'Month=Month=June26',
        //
        // Multiple params — join with &:
        //   'extra_parameters' => 'Month=Month=June26&decLang=german_ch&wave=1',
        '230304' => [
            'allowed_countries' => null,
            'extra_parameters'  => 'Month=June26',
        ],
        // Replaces old JS: if (src == 260503) redirect += "&decLang=german_ch"
        '250604' => [
            'allowed_countries' => null,
            'extra_parameters'  => 'decLang=german_ch&source=panel',
        ],

        // Replaces old JS: if (src == 250604) redirect += "&varc1=" + varc1
        // varc1 is dynamic — pass on router URL: router.php?surveyid=250604&varc1=VALUE
        '250604' => [
            'allowed_countries' => null,
            'extra_parameters'  => null,
        ],
    ];
}

/**
 * Look up the full rule array for a survey ID.
 *
 * @param  string $surveyId Numeric survey ID from URL
 * @return array|null Rule array if configured, null if survey uses defaults
 */
function getSurveyRule(string $surveyId): ?array
{
    $rules = getSurveyRulesMap();

    return $rules[$surveyId] ?? null;
}

/**
 * Get the allowed country list for a survey.
 *
 * Returns null when survey is not configured or has no list —
 * router then applies DEFAULT_ALLOWED_COUNTRIES (US only).
 *
 * @param  string $surveyId Numeric survey ID
 * @return string|null Comma-separated ISO codes, or null for default (US only)
 */
function getSurveyAllowedCountries(string $surveyId): ?string
{
    $rule = getSurveyRule($surveyId);

    if ($rule === null) {
        return null;
    }

    return $rule['allowed_countries'] ?? null;
}

/**
 * Get static extra query parameters to append to Forsta redirect URL.
 *
 * Multiple params: "key1=val1&key2=val2&key3=val3"
 * Do not include leading ? or &. Do not include list, sguid, or src (router sets those).
 *
 * @param  string $surveyId Numeric survey ID
 * @return string|null Query string fragment, or null if none configured
 */
function getSurveyExtraParameters(string $surveyId): ?string
{
    $rule = getSurveyRule($surveyId);

    if ($rule === null) {
        return null;
    }

    $params = $rule['extra_parameters'] ?? null;

    return ($params !== null && trim($params) !== '') ? $params : null;
}
