<?php
/**
 * AER Survey Panel Router — Respondent Business Logic
 * ====================================================
 *
 * Manages respondent records and survey participation in MySQL.
 *
 * KEY CONCEPTS:
 *   - One respondents row per unique IP address
 *   - survey_participation tracks each IP + surveyid combination (unique)
 *   - duplicate_attempts logs blocked retries (same IP re-entering same survey)
 *
 * DUPLICATE DETECTION:
 *   Same IP + same surveyid = duplicate → duplicate.html (no Forsta redirect)
 *
 * All writes use PDO prepared statements via Database class.
 */

declare(strict_types=1);

if (!defined('AER_ROUTER')) {
    exit;
}

class RespondentService
{
    /**
     * Find existing respondent by IP or insert a new record.
     *
     * On first visit: INSERT with GEO data, metadata, first_seen=NOW(), counters=0.
     * On return visit: UPDATE GEO/metadata and last_seen (preserves first_seen, counters).
     *
     * @param  string               $ip   Client IP address
     * @param  array<string,mixed>  $geo  Normalized data from GeoLookup::lookup()
     * @param  array<string,mixed>  $meta From getRequestMetadata() (browser, UA, referer)
     * @return array<string,mixed> Full respondents table row
     */
    public static function findOrCreate(string $ip, array $geo, array $meta): array
    {
        $existing = Database::fetchOne(
            'SELECT * FROM respondents WHERE ip = ? LIMIT 1',
            [$ip]
        );

        if ($existing !== null) {
            self::updateRespondentGeo((int) $existing['id'], $geo, $meta);
            return Database::fetchOne(
                'SELECT * FROM respondents WHERE id = ? LIMIT 1',
                [$existing['id']]
            ) ?? $existing;
        }

        $id = Database::insert(
            'INSERT INTO respondents (
                ip, country_code, country, region_name, city, postal,
                latitude, longitude, timezone, isp, organization_name, asn_number,
                connection_type, vpn_flag, proxy_flag, tor_flag,
                browser, language_header, user_agent, referer,
                first_seen, last_seen, total_surveys, duplicate_attempts
            ) VALUES (
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?, ?,
                NOW(), NOW(), 0, 0
            )',
            [
                $ip,
                $geo['country_code'],
                $geo['country'],
                $geo['region_name'],
                $geo['city'],
                $geo['postal'],
                $geo['latitude'],
                $geo['longitude'],
                $geo['timezone'],
                $geo['isp'],
                $geo['organization_name'],
                $geo['asn_number'],
                $geo['connection_type'],
                $geo['vpn_flag'],
                $geo['proxy_flag'],
                $geo['tor_flag'],
                $meta['browser'],
                $meta['language'],
                $meta['user_agent'],
                $meta['referer'],
            ]
        );

        Logger::info('New respondent created', ['ip' => $ip, 'id' => $id]);

        return Database::fetchOne(
            'SELECT * FROM respondents WHERE id = ? LIMIT 1',
            [$id]
        ) ?? [];
    }

    /**
     * Refresh GEO location and browser metadata for a returning respondent.
     *
     * Called when IP already exists in respondents table.
     * Updates last_seen but does NOT reset first_seen or counters.
     *
     * @param int                  $respondentId respondents.id primary key
     * @param array<string,mixed>  $geo          Latest GEO lookup data
     * @param array<string,mixed>  $meta         Latest request metadata
     */
    private static function updateRespondentGeo(int $respondentId, array $geo, array $meta): void
    {
        Database::execute(
            'UPDATE respondents SET
                country_code = ?, country = ?, region_name = ?, city = ?, postal = ?,
                latitude = ?, longitude = ?, timezone = ?,
                isp = ?, organization_name = ?, asn_number = ?, connection_type = ?,
                vpn_flag = ?, proxy_flag = ?, tor_flag = ?,
                browser = ?, language_header = ?, user_agent = ?, referer = ?,
                last_seen = NOW()
            WHERE id = ?',
            [
                $geo['country_code'],
                $geo['country'],
                $geo['region_name'],
                $geo['city'],
                $geo['postal'],
                $geo['latitude'],
                $geo['longitude'],
                $geo['timezone'],
                $geo['isp'],
                $geo['organization_name'],
                $geo['asn_number'],
                $geo['connection_type'],
                $geo['vpn_flag'],
                $geo['proxy_flag'],
                $geo['tor_flag'],
                $meta['browser'],
                $meta['language'],
                $meta['user_agent'],
                $meta['referer'],
                $respondentId,
            ]
        );
    }

    /**
     * Check whether this IP has already completed (entered) this survey.
     *
     * Looks up survey_participation for unique (respondent_id + surveyid) pair.
     *
     * @param  int    $respondentId respondents.id
     * @param  string $surveyId     Numeric survey ID from URL
     * @return bool True if participation record exists (duplicate)
     */
    public static function hasParticipated(int $respondentId, string $surveyId): bool
    {
        $row = Database::fetchOne(
            'SELECT id FROM survey_participation
             WHERE respondent_id = ? AND surveyid = ? LIMIT 1',
            [$respondentId, $surveyId]
        );

        return $row !== null;
    }

    /**
     * Log a blocked duplicate attempt and increment respondent duplicate counter.
     *
     * Runs in a transaction:
     *   1. INSERT into duplicate_attempts (ip, country, city, isp, surveyid, timestamp)
     *   2. UPDATE respondents SET duplicate_attempts = duplicate_attempts + 1
     *
     * Called before redirecting to duplicate.html.
     *
     * @param array<string,mixed> $respondent Full respondents row
     * @param string              $surveyId   Survey being retried
     */
    public static function recordDuplicate(array $respondent, string $surveyId): void
    {
        Database::beginTransaction();

        try {
            Database::insert(
                'INSERT INTO duplicate_attempts (respondent_id, surveyid, ip, country, city, isp)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $respondent['id'],
                    $surveyId,
                    $respondent['ip'],
                    $respondent['country'],
                    $respondent['city'],
                    $respondent['isp'],
                ]
            );

            Database::execute(
                'UPDATE respondents SET duplicate_attempts = duplicate_attempts + 1, last_seen = NOW()
                 WHERE id = ?',
                [$respondent['id']]
            );

            Database::commit();

            Logger::warning('Duplicate survey attempt blocked', [
                'respondent_id' => $respondent['id'],
                'surveyid'      => $surveyId,
                'ip'            => $respondent['ip'],
            ]);
        } catch (Throwable $e) {
            Database::rollback();
            Logger::error('Failed to record duplicate attempt', [
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Record successful survey entry and increment total_surveys counter.
     *
     * Runs in a transaction:
     *   1. INSERT into survey_participation (sguid, redirect_url, surveyid)
     *   2. UPDATE respondents SET total_surveys = total_surveys + 1
     *
     * Called immediately before redirecting to Forsta.
     *
     * @param int    $respondentId respondents.id
     * @param string $surveyId     Survey ID
     * @param string $sguid        Generated unique ID passed to Forsta
     * @param string $redirectUrl  Full Forsta URL (stored for audit/debug)
     */
    public static function recordParticipation(
        int $respondentId,
        string $surveyId,
        string $sguid,
        string $redirectUrl
    ): void {
        Database::beginTransaction();

        try {
            Database::insert(
                'INSERT INTO survey_participation (respondent_id, surveyid, sguid, redirect_url)
                 VALUES (?, ?, ?, ?)',
                [$respondentId, $surveyId, $sguid, $redirectUrl]
            );

            Database::execute(
                'UPDATE respondents SET total_surveys = total_surveys + 1, last_seen = NOW()
                 WHERE id = ?',
                [$respondentId]
            );

            Database::commit();

            Logger::info('Survey participation recorded', [
                'respondent_id' => $respondentId,
                'surveyid'      => $surveyId,
                'sguid'         => $sguid,
            ]);
        } catch (Throwable $e) {
            Database::rollback();
            Logger::error('Failed to record participation', [
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Get all survey participation records for a respondent (newest first).
     *
     * Used for admin/history display if needed in future.
     *
     * @param  int $respondentId respondents.id
     * @return array<int,array<string,mixed>> Rows from survey_participation
     */
    public static function getSurveyHistory(int $respondentId): array
    {
        return Database::fetchAll(
            'SELECT surveyid, sguid, redirect_url, created_at
             FROM survey_participation
             WHERE respondent_id = ?
             ORDER BY created_at DESC',
            [$respondentId]
        );
    }

    /**
     * Build WHERE clause for duplicate report filters.
     *
     * @param  array{
     *   ip?: string,
     *   surveyid?: string|null,
     *   location?: string,
     *   fraud?: string,
     *   participation?: string
     * } $filters
     * @return array{0: string, 1: array<int|string,mixed>}
     */
    private static function buildDuplicateFilterWhere(array $filters): array
    {
        $conditions = [];
        $params     = [];

        if (!empty($filters['ip'])) {
            $conditions[] = 'da.ip LIKE ?';
            $params[]     = '%' . $filters['ip'] . '%';
        }

        if (!empty($filters['surveyid'])) {
            $conditions[] = 'da.surveyid = ?';
            $params[]     = $filters['surveyid'];
        }

        if (!empty($filters['location'])) {
            $conditions[] = '(
                r.country LIKE ? OR r.country_code LIKE ? OR r.region_name LIKE ?
                OR r.city LIKE ? OR r.postal LIKE ? OR da.country LIKE ? OR da.city LIKE ?
            )';
            $loc      = '%' . $filters['location'] . '%';
            $params   = array_merge($params, array_fill(0, 7, $loc));
        }

        if (!empty($filters['fraud'])) {
            $conditions[] = match ($filters['fraud']) {
                'vpn'   => 'r.vpn_flag = 1',
                'proxy' => 'r.proxy_flag = 1',
                'tor'   => 'r.tor_flag = 1',
                'any'   => '(r.vpn_flag = 1 OR r.proxy_flag = 1 OR r.tor_flag = 1)',
                default => '1=1',
            };
        }

        if (!empty($filters['participation'])) {
            $conditions[] = 'sp.sguid LIKE ?';
            $params[]     = '%' . $filters['participation'] . '%';
        }

        $where = $conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '';

        return [$where, $params];
    }

    /**
     * Full duplicate attempt report joined with respondent and original participation.
     *
     * @param  array{
     *   ip?: string,
     *   surveyid?: string|null,
     *   location?: string,
     *   fraud?: string,
     *   participation?: string
     * }  $filters Column filters (empty = show all)
     * @param  int    $limit   Max rows (newest first)
     * @return array<int,array<string,mixed>>
     */
    public static function getDuplicateReport(array $filters = [], int $limit = 500): array
    {
        $limit = max(1, min($limit, 2000));

        [$where, $params] = self::buildDuplicateFilterWhere($filters);

        $sql = 'SELECT
            da.id AS duplicate_id,
            da.surveyid,
            da.ip,
            da.country AS attempt_country,
            da.city AS attempt_city,
            da.isp AS attempt_isp,
            da.created_at AS attempted_at,
            r.id AS respondent_id,
            r.country_code,
            r.country,
            r.region_name,
            r.city,
            r.postal,
            r.latitude,
            r.longitude,
            r.timezone,
            r.isp,
            r.organization_name,
            r.asn_number,
            r.connection_type,
            r.vpn_flag,
            r.proxy_flag,
            r.tor_flag,
            r.browser,
            r.language_header,
            r.user_agent,
            r.referer,
            r.first_seen,
            r.last_seen,
            r.total_surveys,
            r.duplicate_attempts AS respondent_duplicate_total,
            sp.sguid AS original_sguid,
            sp.created_at AS first_participation_at,
            sp.redirect_url AS original_redirect_url
        FROM duplicate_attempts da
        INNER JOIN respondents r ON r.id = da.respondent_id
        LEFT JOIN survey_participation sp
            ON sp.respondent_id = da.respondent_id AND sp.surveyid = da.surveyid'
        . $where
        . ' ORDER BY da.created_at DESC LIMIT ' . $limit;

        return Database::fetchAll($sql, $params);
    }

    /**
     * Summary counts for duplicate report dashboard (respects same filters).
     *
     * @param  array<string,mixed> $filters
     * @return array{
     *   total_attempts: int,
     *   unique_ips: int,
     *   unique_surveys: int
     * }
     */
    public static function getDuplicateSummary(array $filters = []): array
    {
        [$where, $params] = self::buildDuplicateFilterWhere($filters);

        $totals = Database::fetchOne(
            'SELECT
                COUNT(*) AS total_attempts,
                COUNT(DISTINCT da.ip) AS unique_ips,
                COUNT(DISTINCT da.surveyid) AS unique_surveys
             FROM duplicate_attempts da
             INNER JOIN respondents r ON r.id = da.respondent_id
             LEFT JOIN survey_participation sp
                ON sp.respondent_id = da.respondent_id AND sp.surveyid = da.surveyid'
            . $where,
            $params
        );

        return [
            'total_attempts'  => (int) ($totals['total_attempts'] ?? 0),
            'unique_ips'      => (int) ($totals['unique_ips'] ?? 0),
            'unique_surveys'  => (int) ($totals['unique_surveys'] ?? 0),
        ];
    }

    /**
     * Distinct survey IDs that appear in duplicate_attempts (for filter dropdown).
     *
     * @return string[]
     */
    public static function getDuplicateSurveyIds(): array
    {
        $rows = Database::fetchAll(
            'SELECT DISTINCT surveyid FROM duplicate_attempts ORDER BY surveyid ASC'
        );

        return array_map(static fn(array $row): string => (string) $row['surveyid'], $rows);
    }
}
