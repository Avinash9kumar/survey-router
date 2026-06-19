<?php
/**
 * AER Survey Panel Router — GEO Lookup (ipwhois.pro + Cache)
 * ===========================================================
 *
 * Resolves IP address to location, ISP, and fraud flags via ipwhois.pro API.
 * Results cached in ip_cache MySQL table to avoid API calls on every request.
 *
 * Cache TTL: GEO_CACHE_TTL_HOURS (default 24 hours)
 *
 * Data returned (normalized array):
 *   ip, country_code, country, region_name, city, postal,
 *   latitude, longitude, timezone, isp, organization_name, asn_number,
 *   connection_type, vpn_flag, proxy_flag, tor_flag, raw_response
 *
 * API endpoint: GET https://ipwhois.pro/{ip}?key={API_KEY}
 */

declare(strict_types=1);

if (!defined('AER_ROUTER')) {
    exit;
}

class GeoLookup
{
    /**
     * Main entry point — get GEO data for an IP address.
     *
     * Flow:
     *   1. Check ip_cache table for valid (non-expired) entry → return cached
     *   2. Call ipwhois.pro API → parse response
     *   3. Save to ip_cache → return fresh data
     *
     * On API failure returns emptyGeoData() with null fields (does not throw).
     *
     * @param  string $ip Client IP from getClientIp()
     * @return array<string,mixed> Normalized GEO data array
     */
    public static function lookup(string $ip): array
    {
        $cached = self::getFromCache($ip);
        if ($cached !== null) {
            Logger::debug('GEO cache hit', ['ip' => $ip]);
            return $cached;
        }

        $data = self::fetchFromApi($ip);
        self::saveToCache($ip, $data);

        return $data;
    }

    /**
     * Read a non-expired GEO result from ip_cache table.
     *
     * @param  string $ip IP address to look up
     * @return array<string,mixed>|null Normalized GEO array or null if miss/expired
     */
    private static function getFromCache(string $ip): ?array
    {
        try {
            $row = Database::fetchOne(
                'SELECT * FROM ip_cache WHERE ip = ? AND expires_at > NOW() LIMIT 1',
                [$ip]
            );

            if ($row === null) {
                return null;
            }

            return self::normalizeGeoData($row, true);
        } catch (Throwable $e) {
            Logger::error('GEO cache read failed', ['ip' => $ip, 'error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Call ipwhois.pro REST API for IP geolocation and security data.
     *
     * Requires IPWHOIS_API_KEY in .env (paid plan for VPN/proxy/TOR flags).
     * Uses file_get_contents with 10s timeout — compatible with Hostinger shared hosting.
     *
     * @param  string $ip IP address to look up
     * @return array<string,mixed> Parsed GEO array or emptyGeoData() on failure
     */
    private static function fetchFromApi(string $ip): array
    {
        if (IPWHOIS_API_KEY === '') {
            Logger::error('IPWHOIS API key not configured');
            return self::emptyGeoData($ip);
        }

        $url = IPWHOIS_API_URL . '/' . rawurlencode($ip) . '?key=' . rawurlencode(IPWHOIS_API_KEY);

        $context = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'timeout'       => 10,
                'ignore_errors' => true,
                'header'        => "Accept: application/json\r\nUser-Agent: AER-Survey-Router/1.0\r\n",
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            Logger::error('GEO API request failed', ['ip' => $ip]);
            return self::emptyGeoData($ip);
        }

        $json = json_decode($response, true);

        if (!is_array($json)) {
            Logger::error('GEO API invalid JSON', ['ip' => $ip]);
            return self::emptyGeoData($ip);
        }

        if (empty($json['success'])) {
            $message = $json['message'] ?? 'Unknown API error';
            Logger::warning('GEO API returned failure', ['ip' => $ip, 'message' => $message]);
            return self::emptyGeoData($ip);
        }

        Logger::info('GEO API lookup successful', ['ip' => $ip]);

        return self::parseApiResponse($json);
    }

    /**
     * Map ipwhois.pro JSON response to internal normalized field names.
     *
     * Maps API fields → DB/respondent columns:
     *   region → region_name
     *   connection.org → organization_name
     *   connection.asn → asn_number
     *   security.vpn/proxy/tor → vpn_flag/proxy_flag/tor_flag (0 or 1)
     *
     * @param  array<string,mixed> $json Raw API JSON decoded array
     * @return array<string,mixed> Normalized GEO data
     */
    private static function parseApiResponse(array $json): array
    {
        $connection = $json['connection'] ?? [];
        $security   = $json['security'] ?? [];
        $timezone   = $json['timezone'] ?? [];

        $timezoneId = is_array($timezone) ? ($timezone['id'] ?? null) : (is_string($timezone) ? $timezone : null);

        return [
            'ip'                => $json['ip'] ?? null,
            'country_code'      => $json['country_code'] ?? null,
            'country'           => $json['country'] ?? null,
            'region_name'       => $json['region'] ?? null,
            'city'              => $json['city'] ?? null,
            'postal'            => $json['postal'] ?? null,
            'latitude'          => isset($json['latitude']) ? (float) $json['latitude'] : null,
            'longitude'         => isset($json['longitude']) ? (float) $json['longitude'] : null,
            'timezone'          => $timezoneId,
            'isp'               => $connection['isp'] ?? null,
            'organization_name' => $connection['org'] ?? null,
            'asn_number'        => isset($connection['asn']) ? (string) $connection['asn'] : null,
            'connection_type'   => $connection['type'] ?? ($json['type'] ?? null),
            'vpn_flag'          => !empty($security['vpn']) ? 1 : 0,
            'proxy_flag'        => !empty($security['proxy']) ? 1 : 0,
            'tor_flag'          => !empty($security['tor']) ? 1 : 0,
            'raw_response'      => $json,
        ];
    }

    /**
     * Convert ip_cache DB row or cached raw JSON back to normalized GEO array.
     *
     * When fromCache=true, re-parses raw_response JSON for freshest field mapping.
     *
     * @param  array<string,mixed> $row       Database row from ip_cache
     * @param  bool                $fromCache Whether row came from cache table
     * @return array<string,mixed> Normalized GEO data
     */
    private static function normalizeGeoData(array $row, bool $fromCache = false): array
    {
        if ($fromCache && !empty($row['raw_response'])) {
            $raw = json_decode($row['raw_response'], true);
            if (is_array($raw)) {
                return self::parseApiResponse($raw);
            }
        }

        return [
            'ip'                => $row['ip'] ?? null,
            'country_code'      => $row['country_code'] ?? null,
            'country'           => $row['country'] ?? null,
            'region_name'       => $row['region_name'] ?? null,
            'city'              => $row['city'] ?? null,
            'postal'            => $row['postal'] ?? null,
            'latitude'          => isset($row['latitude']) ? (float) $row['latitude'] : null,
            'longitude'         => isset($row['longitude']) ? (float) $row['longitude'] : null,
            'timezone'          => $row['timezone'] ?? null,
            'isp'               => $row['isp'] ?? null,
            'organization_name' => $row['organization_name'] ?? null,
            'asn_number'        => $row['asn_number'] ?? null,
            'connection_type'   => $row['connection_type'] ?? null,
            'vpn_flag'          => (int) ($row['vpn_flag'] ?? 0),
            'proxy_flag'        => (int) ($row['proxy_flag'] ?? 0),
            'tor_flag'          => (int) ($row['tor_flag'] ?? 0),
            'raw_response'      => $row['raw_response'] ?? null,
        ];
    }

    /**
     * Store GEO API result in ip_cache table (INSERT or UPDATE on duplicate IP).
     *
     * Sets expires_at = NOW() + GEO_CACHE_TTL_HOURS.
     * Stores full raw JSON for accurate re-parsing on cache hits.
     *
     * @param string               $ip   IP address cached
     * @param array<string,mixed>  $data Normalized GEO data from parseApiResponse()
     */
    private static function saveToCache(string $ip, array $data): void
    {
        try {
            $ttlHours = GEO_CACHE_TTL_HOURS;
            $rawJson  = json_encode($data['raw_response'] ?? $data, JSON_UNESCAPED_UNICODE);

            Database::execute(
                'INSERT INTO ip_cache (
                    ip, raw_response, country_code, country, region_name, city, postal,
                    latitude, longitude, timezone, isp, organization_name, asn_number,
                    connection_type, vpn_flag, proxy_flag, tor_flag, cached_at, expires_at
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? HOUR)
                )
                ON DUPLICATE KEY UPDATE
                    raw_response = VALUES(raw_response),
                    country_code = VALUES(country_code),
                    country = VALUES(country),
                    region_name = VALUES(region_name),
                    city = VALUES(city),
                    postal = VALUES(postal),
                    latitude = VALUES(latitude),
                    longitude = VALUES(longitude),
                    timezone = VALUES(timezone),
                    isp = VALUES(isp),
                    organization_name = VALUES(organization_name),
                    asn_number = VALUES(asn_number),
                    connection_type = VALUES(connection_type),
                    vpn_flag = VALUES(vpn_flag),
                    proxy_flag = VALUES(proxy_flag),
                    tor_flag = VALUES(tor_flag),
                    cached_at = NOW(),
                    expires_at = DATE_ADD(NOW(), INTERVAL ? HOUR)',
                [
                    $ip,
                    $rawJson,
                    $data['country_code'],
                    $data['country'],
                    $data['region_name'],
                    $data['city'],
                    $data['postal'],
                    $data['latitude'],
                    $data['longitude'],
                    $data['timezone'],
                    $data['isp'],
                    $data['organization_name'],
                    $data['asn_number'],
                    $data['connection_type'],
                    $data['vpn_flag'],
                    $data['proxy_flag'],
                    $data['tor_flag'],
                    $ttlHours,
                    $ttlHours,
                ]
            );
        } catch (Throwable $e) {
            Logger::error('GEO cache write failed', ['ip' => $ip, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Return empty GEO structure when API unavailable or IP unknown.
     *
     * Allows router to continue — country check will block if country_code is null.
     *
     * @param  string $ip Client IP address
     * @return array<string,mixed> GEO array with null fields and zero fraud flags
     */
    private static function emptyGeoData(string $ip): array
    {
        return [
            'ip'                => $ip,
            'country_code'      => null,
            'country'           => null,
            'region_name'       => null,
            'city'              => null,
            'postal'            => null,
            'latitude'          => null,
            'longitude'         => null,
            'timezone'          => null,
            'isp'               => null,
            'organization_name' => null,
            'asn_number'        => null,
            'connection_type'   => null,
            'vpn_flag'          => 0,
            'proxy_flag'        => 0,
            'tor_flag'          => 0,
            'raw_response'      => null,
        ];
    }
}
