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
     * @param bool   $allowRetest  AERAdminNIP: refresh existing row instead of blocking duplicate
     */
    public static function recordParticipation(
        int $respondentId,
        string $surveyId,
        string $sguid,
        string $redirectUrl,
        bool $allowRetest = false
    ): void {
        if ($allowRetest && self::hasParticipated($respondentId, $surveyId)) {
            Database::beginTransaction();

            try {
                Database::execute(
                    'UPDATE survey_participation
                     SET sguid = ?, redirect_url = ?, status = NULL, returned_at = NULL,
                         incentive_email = NULL, email_submitted_at = NULL
                     WHERE respondent_id = ? AND surveyid = ?',
                    [$sguid, $redirectUrl, $respondentId, $surveyId]
                );

                Database::execute(
                    'UPDATE respondents SET last_seen = NOW() WHERE id = ?',
                    [$respondentId]
                );

                Database::commit();

                Logger::info('Admin NIP participation refreshed for retest', [
                    'respondent_id' => $respondentId,
                    'surveyid'      => $surveyId,
                    'sguid'         => $sguid,
                ]);
            } catch (Throwable $e) {
                Database::rollback();
                Logger::error('Failed to refresh participation for admin retest', [
                    'error' => $e->getMessage(),
                ]);
                throw $e;
            }

            return;
        }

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
     * Look up a participation record by SGUID issued by the panel router.
     *
     * Used when respondents return from Forsta to validate the link is genuine.
     *
     * @param  string $sguid Panel-generated SGUID from ?sguid=
     * @return array<string,mixed>|null Full survey_participation row, or null
     */
    public static function findParticipationBySguid(string $sguid): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM survey_participation WHERE sguid = ? LIMIT 1',
            [$sguid]
        );
    }

    /**
     * Check whether an SGUID is valid for verification API use.
     *
     * Returns true only when the SGUID exists in the panel and has not yet
     * returned with comp, term, or quotafull status.
     */
    public static function isPanelSguid(string $sguid): bool
    {
        $row = Database::fetchOne(
            'SELECT status FROM survey_participation WHERE sguid = ? LIMIT 1',
            [$sguid]
        );

        if ($row === null) {
            return false;
        }

        $status = strtolower(trim((string) ($row['status'] ?? '')));

        return !in_array($status, ['comp', 'term', 'quotafull'], true);
    }

    /**
     * Normalize a stored or requested survey return status.
     */
    private static function normalizeReturnStatus(?string $status): ?string
    {
        if ($status === null || $status === '') {
            return null;
        }

        $status = strtolower(trim($status));

        return in_array($status, ['comp', 'term', 'quotafull'], true) ? $status : null;
    }

    /**
     * Resolve client IP stored for a participation record.
     */
    public static function resolveParticipationIp(array $participation): ?string
    {
        $respondentId = (int) ($participation['respondent_id'] ?? 0);

        if ($respondentId <= 0) {
            return null;
        }

        $row = Database::fetchOne(
            'SELECT ip FROM respondents WHERE id = ? LIMIT 1',
            [$respondentId]
        );

        if ($row === null) {
            return null;
        }

        $ip = trim((string) ($row['ip'] ?? ''));

        return $ip !== '' ? $ip : null;
    }

    /**
     * Find a completed (status=comp) participation for the same IP and survey.
     */
    public static function findIpCompletionForSurvey(string $ip, string $surveyId, ?string $excludeSguid = null): ?array
    {
        $sql = 'SELECT sp.*
                FROM survey_participation sp
                INNER JOIN respondents r ON r.id = sp.respondent_id
                WHERE r.ip = ? AND sp.surveyid = ? AND sp.status = ?';
        $params = [$ip, $surveyId, 'comp'];

        if ($excludeSguid !== null) {
            $sql .= ' AND sp.sguid != ?';
            $params[] = $excludeSguid;
        }

        $sql .= ' LIMIT 1';

        return Database::fetchOne($sql, $params);
    }

    /**
     * Find a saved incentive email for the same IP and survey on another participation row.
     */
    public static function findIpIncentiveEmailForSurvey(string $ip, string $surveyId, ?string $excludeSguid = null): ?string
    {
        $sql = 'SELECT sp.incentive_email
                FROM survey_participation sp
                INNER JOIN respondents r ON r.id = sp.respondent_id
                WHERE r.ip = ? AND sp.surveyid = ?
                  AND sp.incentive_email IS NOT NULL
                  AND sp.incentive_email != \'\'';
        $params = [$ip, $surveyId];

        if ($excludeSguid !== null) {
            $sql .= ' AND sp.sguid != ?';
            $params[] = $excludeSguid;
        }

        $sql .= ' LIMIT 1';

        $row = Database::fetchOne($sql, $params);

        if ($row === null) {
            return null;
        }

        $email = trim((string) ($row['incentive_email'] ?? ''));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return strtolower($email);
    }

    /**
     * Verify this IP has not already completed or claimed an incentive for the survey.
     *
     * @return 'ip_already_completed'|'ip_already_has_email'|null
     */
    public static function checkIpSurveyRewardEligibility(string $ip, string $surveyId, string $sguid): ?string
    {
        if (self::findIpCompletionForSurvey($ip, $surveyId, $sguid) !== null) {
            return 'ip_already_completed';
        }

        if (self::findIpIncentiveEmailForSurvey($ip, $surveyId, $sguid) !== null) {
            return 'ip_already_has_email';
        }

        return null;
    }

    /**
     * Persist return status on the respondent's first landing visit only.
     *
     * @param  string $sguid  Valid panel SGUID
     * @param  string $status comp | term | quotafull
     * @return bool True when this request recorded the first return
     */
    public static function recordFirstReturnStatus(string $sguid, string $status): bool
    {
        $updated = Database::execute(
            'UPDATE survey_participation
             SET status = ?, returned_at = NOW()
             WHERE sguid = ?
               AND (status IS NULL OR status = \'\')',
            [$status, $sguid]
        );

        if ($updated > 0) {
            Logger::info('Survey return recorded (first visit)', [
                'sguid'  => $sguid,
                'status' => $status,
            ]);
        }

        return $updated > 0;
    }

    /**
     * Store first return or verify landing URL params match the database record.
     *
     * Return status and survey ID are immutable after the first valid landing hit.
     * URL tampering (e.g. term → comp) is rejected before any page is rendered.
     *
     * @return array{
     *   valid: bool,
     *   status: string|null,
     *   participation: array<string,mixed>|null,
     *   error: 'unknown_sguid'|'survey_mismatch'|'status_mismatch'|'record_failed'|'ip_already_completed'|'ip_already_has_email'|null
     * }
     */
    public static function processLandingReturn(string $sguid, string $surveyId, string $status): array
    {
        $participation = self::findParticipationBySguid($sguid);

        if ($participation === null) {
            return [
                'valid'         => false,
                'status'        => null,
                'participation' => null,
                'error'         => 'unknown_sguid',
            ];
        }

        if ((string) $participation['surveyid'] !== $surveyId) {
            return [
                'valid'         => false,
                'status'        => null,
                'participation' => $participation,
                'error'         => 'survey_mismatch',
            ];
        }

        $requested = self::normalizeReturnStatus($status);

        if ($requested === null) {
            return [
                'valid'         => false,
                'status'        => null,
                'participation' => $participation,
                'error'         => 'status_mismatch',
            ];
        }

        $stored = self::normalizeReturnStatus(
            trim((string) ($participation['status'] ?? '')) ?: null
        );

        if ($stored === null) {
            if ($requested === 'comp') {
                $ip = self::resolveParticipationIp($participation);

                if ($ip !== null) {
                    $ipBlock = self::checkIpSurveyRewardEligibility($ip, $surveyId, $sguid);

                    if ($ipBlock !== null) {
                        Logger::warning('Landing blocked — IP already completed or claimed reward', [
                            'sguid'    => $sguid,
                            'surveyid' => $surveyId,
                            'ip'       => $ip,
                            'reason'   => $ipBlock,
                        ]);

                        return [
                            'valid'         => false,
                            'status'        => null,
                            'participation' => $participation,
                            'error'         => $ipBlock,
                        ];
                    }
                }
            }

            if (!self::recordFirstReturnStatus($sguid, $requested)) {
                $participation = self::findParticipationBySguid($sguid) ?? $participation;
                $stored = self::normalizeReturnStatus(
                    trim((string) ($participation['status'] ?? '')) ?: null
                );

                if ($stored === null) {
                    return [
                        'valid'         => false,
                        'status'        => null,
                        'participation' => $participation,
                        'error'         => 'record_failed',
                    ];
                }
            } else {
                $stored = $requested;
                $participation = self::findParticipationBySguid($sguid) ?? $participation;
            }
        }

        if ($stored !== $requested) {
            Logger::warning('Landing return URL tampered — status mismatch', [
                'sguid'            => $sguid,
                'surveyid'         => $surveyId,
                'requested_status' => $requested,
                'stored_status'    => $stored,
            ]);

            return [
                'valid'         => false,
                'status'        => $stored,
                'participation' => $participation,
                'error'         => 'status_mismatch',
            ];
        }

        if ($stored === 'comp') {
            $ip = self::resolveParticipationIp($participation);

            if ($ip !== null && self::findIpIncentiveEmailForSurvey($ip, $surveyId, $sguid) !== null) {
                Logger::warning('Landing blocked — IP already submitted incentive email', [
                    'sguid'    => $sguid,
                    'surveyid' => $surveyId,
                    'ip'       => $ip,
                ]);

                return [
                    'valid'         => true,
                    'status'        => $stored,
                    'participation' => $participation,
                    'error'         => 'ip_already_has_email',
                ];
            }
        }

        return [
            'valid'         => true,
            'status'        => $stored,
            'participation' => $participation,
            'error'         => null,
        ];
    }

    /**
     * Load stored survey return data for displaying the clean landing page.
     *
     * @return array{
     *   valid: bool,
     *   surveyid: string,
     *   status: string,
     *   participation: array<string,mixed>|null
     * }
     */
    public static function getLandingDisplayContext(string $sguid): array
    {
        $participation = self::findParticipationBySguid($sguid);

        if ($participation === null) {
            return [
                'valid'         => false,
                'surveyid'      => '',
                'status'        => 'term',
                'participation' => null,
            ];
        }

        $status = self::normalizeReturnStatus(
            trim((string) ($participation['status'] ?? '')) ?: null
        );

        return [
            'valid'         => true,
            'surveyid'      => (string) $participation['surveyid'],
            'status'        => $status ?? 'term',
            'participation' => $participation,
        ];
    }

    /**
     * @deprecated Use recordFirstReturnStatus() via processLandingReturn()
     */
    public static function recordReturnStatus(string $sguid, string $status): bool
    {
        return self::recordFirstReturnStatus($sguid, $status);
    }

    /**
     * Read a saved incentive email for a participation record.
     *
     * @param  string $sguid Panel SGUID
     * @return string|null Normalized email when stored and valid, otherwise null
     */
    public static function getSavedIncentiveEmail(string $sguid): ?string
    {
        $row = Database::fetchOne(
            'SELECT incentive_email FROM survey_participation WHERE sguid = ? LIMIT 1',
            [$sguid]
        );

        if ($row === null) {
            return null;
        }

        $email = trim((string) ($row['incentive_email'] ?? ''));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return strtolower($email);
    }

    /**
     * Check whether an incentive email has been saved for this SGUID.
     */
    public static function hasIncentiveEmail(string $sguid): bool
    {
        return self::getSavedIncentiveEmail($sguid) !== null;
    }

    /**
     * Store incentive email for a valid completed survey return.
     *
     * Uses a transaction, verifies the row exists, writes the email, then
     * re-reads the row to confirm persistence before committing.
     *
     * @param  string $sguid Valid panel SGUID
     * @param  string $email Validated email address
     * @throws RuntimeException When the record is missing or save cannot be verified
     * @throws PDOException On database errors
     */
    public static function recordIncentiveEmail(string $sguid, string $email): void
    {
        Database::beginTransaction();

        try {
            $row = Database::fetchOne(
                'SELECT sp.id, sp.sguid, sp.surveyid, sp.status, sp.incentive_email, sp.respondent_id, r.ip
                 FROM survey_participation sp
                 INNER JOIN respondents r ON r.id = sp.respondent_id
                 WHERE sp.sguid = ?
                 LIMIT 1
                 FOR UPDATE',
                [$sguid]
            );

            if ($row === null) {
                throw new RuntimeException('Participation record not found for SGUID');
            }

            if (self::normalizeReturnStatus((string) ($row['status'] ?? '')) !== 'comp') {
                throw new RuntimeException('Incentive email is only allowed for completed surveys');
            }

            $ip = trim((string) ($row['ip'] ?? ''));

            if ($ip !== '') {
                $ipBlock = self::checkIpSurveyRewardEligibility($ip, (string) $row['surveyid'], $sguid);

                if ($ipBlock === 'ip_already_completed') {
                    throw new RuntimeException('ip_already_completed');
                }

                if ($ipBlock === 'ip_already_has_email') {
                    throw new RuntimeException('ip_email_already_claimed');
                }
            }

            $existing = trim((string) ($row['incentive_email'] ?? ''));

            if ($existing !== '') {
                if (strtolower($existing) === strtolower($email)) {
                    Database::commit();
                    return;
                }

                throw new RuntimeException('Incentive email already recorded for this participation');
            }

            $updated = Database::execute(
                'UPDATE survey_participation
                 SET incentive_email = ?, email_submitted_at = NOW()
                 WHERE sguid = ?
                   AND (incentive_email IS NULL OR incentive_email = \'\')',
                [$email, $sguid]
            );

            if ($updated === 0) {
                throw new RuntimeException('Incentive email was not saved');
            }

            $saved = self::getSavedIncentiveEmail($sguid);

            if ($saved === null || $saved !== strtolower($email)) {
                throw new RuntimeException('Incentive email verification failed after save');
            }

            Database::commit();

            Logger::info('Incentive email recorded', [
                'sguid' => $sguid,
                'email' => $email,
            ]);
        } catch (Throwable $e) {
            Database::rollback();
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
     * Escape user input for SQL LIKE patterns.
     */
    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Build WHERE clause for duplicate report filters.
     *
     * @param  array{
     *   ip?: string,
     *   surveyid?: string|null,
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
     *   fraud?: string,
     *   participation?: string
     * }  $filters Column filters (empty = show all)
     * @param  int    $limit   Max rows (newest first)
     * @return array<int,array<string,mixed>>
     */
    public static function getDuplicateReport(array $filters = [], int $limit = 500): array
    {
        $limit = max(1, min($limit, 50000));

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

    /**
     * Build WHERE clause for landing return report filters.
     *
     * @param  array{
     *   ip?: string,
     *   surveyid?: string|null,
     *   location?: string,
     *   status?: string,
     *   sguid?: string,
     *   email?: string
     * } $filters
     * @return array{0: string, 1: array<int|string,mixed>}
     */
    private static function buildLandingFilterWhere(array $filters): array
    {
        $conditions = [];
        $params     = [];

        if (!empty($filters['ip'])) {
            $conditions[] = 'r.ip LIKE ?';
            $params[]     = '%' . self::escapeLike($filters['ip']) . '%';
        }

        if (!empty($filters['surveyid'])) {
            $conditions[] = 'sp.surveyid = ?';
            $params[]     = $filters['surveyid'];
        }

        if (!empty($filters['sguid'])) {
            $conditions[] = 'sp.sguid LIKE ?';
            $params[]     = '%' . self::escapeLike($filters['sguid']) . '%';
        }

        if (!empty($filters['location'])) {
            $conditions[] = '(
                r.country LIKE ? OR r.country_code LIKE ? OR r.region_name LIKE ?
                OR r.city LIKE ? OR r.postal LIKE ?
            )';
            $loc    = '%' . self::escapeLike($filters['location']) . '%';
            $params = array_merge($params, array_fill(0, 5, $loc));
        }

        if (!empty($filters['status'])) {
            $conditions[] = match ($filters['status']) {
                'pending'   => '(sp.status IS NULL OR sp.status = \'\')',
                'comp'      => 'sp.status = ?',
                'term'      => 'sp.status = ?',
                'quotafull' => 'sp.status = ?',
                default     => '1=1',
            };
            if (in_array($filters['status'], ['comp', 'term', 'quotafull'], true)) {
                $params[] = $filters['status'];
            }
        }

        if (!empty($filters['email'])) {
            $conditions[] = 'sp.incentive_email LIKE ?';
            $params[]     = '%' . self::escapeLike($filters['email']) . '%';
        }

        $where = $conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '';

        return [$where, $params];
    }

    /**
     * Landing return report — participations joined with respondent GEO data.
     *
     * @param  array{
     *   ip?: string,
     *   surveyid?: string|null,
     *   location?: string,
     *   status?: string,
     *   sguid?: string,
     *   email?: string
     * }  $filters
     * @return array<int,array<string,mixed>>
     */
    public static function getLandingReport(array $filters = [], ?int $limit = 500): array
    {
        [$where, $params] = self::buildLandingFilterWhere($filters);

        $sql = 'SELECT
            sp.id AS participation_id,
            sp.surveyid,
            sp.sguid,
            sp.status,
            sp.returned_at,
            sp.incentive_email,
            sp.email_submitted_at,
            sp.redirect_url,
            sp.created_at AS sent_at,
            r.id AS respondent_id,
            r.ip,
            r.country,
            r.country_code,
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
            r.duplicate_attempts
        FROM survey_participation sp
        INNER JOIN respondents r ON r.id = sp.respondent_id'
        . $where
        . ' ORDER BY COALESCE(sp.returned_at, sp.created_at) DESC';

        if ($limit !== null) {
            $limit = max(1, min($limit, 500));
            $sql  .= ' LIMIT ' . $limit;
        }

        return Database::fetchAll($sql, $params);
    }

    /**
     * Summary counts for landing return report.
     *
     * @param  array<string,mixed> $filters
     * @return array{
     *   total: int,
     *   returned: int,
     *   pending: int,
     *   comp: int,
     *   term: int,
     *   quotafull: int,
     *   emails: int
     * }
     */
    public static function getLandingSummary(array $filters = []): array
    {
        [$where, $params] = self::buildLandingFilterWhere($filters);

        $totals = Database::fetchOne(
            'SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN sp.status IS NOT NULL AND sp.status != \'\' THEN 1 ELSE 0 END) AS returned,
                SUM(CASE WHEN sp.status IS NULL OR sp.status = \'\' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN sp.status = \'comp\' THEN 1 ELSE 0 END) AS comp,
                SUM(CASE WHEN sp.status = \'term\' THEN 1 ELSE 0 END) AS term,
                SUM(CASE WHEN sp.status = \'quotafull\' THEN 1 ELSE 0 END) AS quotafull,
                SUM(CASE WHEN sp.incentive_email IS NOT NULL AND sp.incentive_email != \'\' THEN 1 ELSE 0 END) AS emails
             FROM survey_participation sp
             INNER JOIN respondents r ON r.id = sp.respondent_id'
            . $where,
            $params
        );

        return [
            'total'      => (int) ($totals['total'] ?? 0),
            'returned'   => (int) ($totals['returned'] ?? 0),
            'pending'    => (int) ($totals['pending'] ?? 0),
            'comp'       => (int) ($totals['comp'] ?? 0),
            'term'       => (int) ($totals['term'] ?? 0),
            'quotafull'  => (int) ($totals['quotafull'] ?? 0),
            'emails'     => (int) ($totals['emails'] ?? 0),
        ];
    }

    /**
     * Distinct survey IDs in survey_participation (for filter dropdown).
     *
     * @return string[]
     */
    public static function getLandingSurveyIds(): array
    {
        $rows = Database::fetchAll(
            'SELECT DISTINCT surveyid FROM survey_participation ORDER BY surveyid ASC'
        );

        return array_map(static fn(array $row): string => (string) $row['surveyid'], $rows);
    }

    /**
     * @return array<string,string>
     */
    public static function duplicateExportColumns(): array
    {
        return [
            'duplicate_id'               => 'Duplicate ID',
            'surveyid'                   => 'Survey ID',
            'ip'                         => 'IP Address',
            'attempted_at'               => 'Attempted At',
            'attempt_country'            => 'Attempt Country',
            'attempt_city'               => 'Attempt City',
            'attempt_isp'                => 'Attempt ISP',
            'respondent_id'              => 'Respondent ID',
            'country_code'               => 'Country Code',
            'country'                    => 'Country',
            'region_name'                => 'Region',
            'city'                       => 'City',
            'postal'                     => 'Postal',
            'latitude'                   => 'Latitude',
            'longitude'                  => 'Longitude',
            'timezone'                   => 'Timezone',
            'isp'                        => 'ISP',
            'organization_name'          => 'Organization',
            'asn_number'                 => 'ASN',
            'connection_type'            => 'Connection Type',
            'vpn_flag'                   => 'VPN',
            'proxy_flag'                 => 'Proxy',
            'tor_flag'                   => 'TOR',
            'browser'                    => 'Browser',
            'language_header'            => 'Language',
            'user_agent'                 => 'User Agent',
            'referer'                    => 'Referer',
            'first_seen'                 => 'First Seen',
            'last_seen'                  => 'Last Seen',
            'total_surveys'              => 'Total Surveys',
            'respondent_duplicate_total' => 'Respondent Duplicate Total',
            'original_sguid'             => 'Original SGUID',
            'first_participation_at'     => 'First Participation At',
            'original_redirect_url'      => 'Original Redirect URL',
        ];
    }

    /**
     * @return array<string,string>
     */
    public static function landingExportColumns(): array
    {
        return [
            'participation_id'   => 'Participation ID',
            'surveyid'           => 'Survey ID',
            'sguid'              => 'SGUID',
            'status'             => 'Return Status',
            'returned_at'        => 'Returned At',
            'incentive_email'    => 'Email',
            'email_submitted_at' => 'Email Submitted At',
            'redirect_url'       => 'Redirect URL',
            'sent_at'            => 'Sent At',
            'respondent_id'      => 'Respondent ID',
            'ip'                 => 'IP Address',
            'country_code'       => 'Country Code',
            'country'            => 'Country',
            'region_name'        => 'Region',
            'city'               => 'City',
            'postal'             => 'Postal',
            'latitude'           => 'Latitude',
            'longitude'          => 'Longitude',
            'timezone'           => 'Timezone',
            'isp'                => 'ISP',
            'organization_name'  => 'Organization',
            'asn_number'         => 'ASN',
            'connection_type'    => 'Connection Type',
            'vpn_flag'           => 'VPN',
            'proxy_flag'         => 'Proxy',
            'tor_flag'           => 'TOR',
            'browser'            => 'Browser',
            'language_header'    => 'Language',
            'user_agent'         => 'User Agent',
            'referer'            => 'Referer',
            'first_seen'         => 'First Seen',
            'last_seen'          => 'Last Seen',
            'total_surveys'      => 'Total Surveys',
            'duplicate_attempts' => 'Duplicate Attempts',
        ];
    }

    /** @param array<string,mixed> $filters */
    public static function exportDuplicateReport(array $filters): never
    {
        $rows = self::getDuplicateReport($filters, 50000);
        $rows = array_map(static function (array $row): array {
            foreach (['vpn_flag', 'proxy_flag', 'tor_flag'] as $flag) {
                $row[$flag] = ((int) ($row[$flag] ?? 0)) === 1 ? 'Yes' : 'No';
            }

            return $row;
        }, $rows);

        streamCsvDownload(
            'duplicate-report-' . date('Y-m-d-His') . '.csv',
            self::duplicateExportColumns(),
            $rows
        );
    }

    /** @param array<string,mixed> $filters */
    public static function exportLandingReport(array $filters): never
    {
        $rows = self::getLandingReport($filters, null);
        $rows = array_map(static function (array $row): array {
            foreach (['vpn_flag', 'proxy_flag', 'tor_flag'] as $flag) {
                $row[$flag] = ((int) ($row[$flag] ?? 0)) === 1 ? 'Yes' : 'No';
            }

            $status = strtolower(trim((string) ($row['status'] ?? '')));
            $row['status'] = match ($status) {
                'comp'      => 'Complete',
                'term'      => 'Terminate',
                'quotafull' => 'Quota Full',
                default     => $status !== '' ? $status : 'Pending',
            };

            return $row;
        }, $rows);

        streamCsvDownload(
            'landing-report-' . date('Y-m-d-His') . '.csv',
            self::landingExportColumns(),
            $rows
        );
    }
}
