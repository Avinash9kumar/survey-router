# AER Survey Panel Router

Production-ready survey respondent router for Hostinger shared hosting. Routes respondents from LimeSurvey to Forsta surveys with GEO lookup, duplicate detection, fraud flags, and admin debugging.

## Features

- Single entry point (`router.php`) replaces multiple redirect PHP files
- IP-based respondent tracking with full GEO enrichment via [ipwhois.pro](https://ipwhois.pro)
- GEO result caching (`ip_cache` table) to minimize API calls
- Duplicate participation detection per IP + survey ID
- VPN / Proxy / TOR flags from ipwhois.pro security data
- Admin debug modes (AERAdmin = view + redirect button, AQAdmin = view only)
- PDO prepared statements, input validation, protected config
- Daily rotating application logs in `/logs`

## Folder Structure

```
AER Panel_V2/
├── .env.example              # Environment template (copy to .env)
├── .htaccess                 # Web server security rules
├── config.php                # Configuration loader
├── router.php                # Main respondent router
├── duplicates.php            # Admin duplicate attempts report
├── duplicate.html            # Duplicate participation page
├── schema.sql                # Full database schema
├── README.md                 # This file
├── docs/
│   └── HOSTINGER_DEPLOYMENT.md
├── includes/
│   ├── Database.php          # PDO wrapper
│   ├── GeoLookup.php         # ipwhois.pro + cache
│   ├── helpers.php           # Utilities
│   ├── Logger.php            # Daily log rotation
│   ├── RespondentService.php # Business logic
│   └── survey_rules.php      # Per-survey country lists (edit in code)
├── logs/                     # Application logs (auto-created)
└── views/
    ├── admin_debug.php       # Admin debug panel
    └── error.php             # Error page
```

## URL Structure

| Purpose | URL |
|---------|-----|
| Normal respondent | `router.php?surveyid=250604` |
| AER Admin debug | `router.php?surveyid=250604&admin=AERAdmin` |
| AQ Admin debug | `router.php?surveyid=250604&admin=AQAdmin` |
| Duplicate page | `duplicate.html?surveyid=250604` |
| Duplicate report (admin) | `duplicates.php?admin=AQAdmin` |

Only `surveyid` is required for respondents. No respondent ID is passed in the URL.

## Forsta Redirect Format

```
https://selfserve.decipherinc.com/survey/selfserve/3668/{surveyid}?list=2&sguid={sguid}&src={surveyid}
```

SGUID example: `sg_684hjdjfjfjfj` (unique per click, stored in database)

## Quick Start

### 1. Database

Import `schema.sql` into your MySQL database via phpMyAdmin or CLI:

```bash
mysql -u your_user -p your_database < schema.sql
```

### 2. Configuration

Copy the environment template and fill in your values:

```bash
cp .env.example .env
```

Edit `.env`:

```
DB_HOST=localhost
DB_NAME=your_database
DB_USER=your_user
DB_PASS=your_password
IPWHOIS_API_KEY=your_api_key
```

### 3. Deploy Files

Upload all files to your Hostinger `public_html` directory (or subdomain folder). See [Hostinger Deployment Guide](docs/HOSTINGER_DEPLOYMENT.md) for detailed steps.

### 4. Test

- Normal: `https://yourdomain.com/router.php?surveyid=250604`
- Admin: `https://yourdomain.com/router.php?surveyid=250604&admin=AERAdmin`

## Respondent Flow

```
Respondent → router.php
    → Validate surveyid
    → Capture IP
    → GEO lookup (cached)
    → Find/create respondent
    → Check duplicate participation
        → Duplicate: log attempt → duplicate.html
        → New: record participation → Forsta survey
```

## Database Tables

| Table | Purpose |
|-------|---------|
| `respondents` | One row per unique IP with GEO and metadata |
| `survey_participation` | Survey completion history per respondent |
| `duplicate_attempts` | Log of blocked duplicate attempts |
| `ip_cache` | Cached GEO API responses |

## Survey Rules (code only)

Edit `includes/survey_rules.php` — no database table required.

```php
return [
    '250604' => [
        'allowed_countries' => 'GB,DE,ES,IT,GR,PL,RO,DK,NO,SE,FI',
        'extra_parameters'  => null,
    ],
];
```

| Config | Behavior |
|--------|----------|
| Survey **not listed** | **US only** (see `DEFAULT_ALLOWED_COUNTRIES` in config) |
| `allowed_countries` set | **Only listed countries** (US blocked unless included) |
| Admin URLs | **India only** (see `ADMIN_ALLOWED_COUNTRIES` in config) |

## Admin Modes

| Key | Mode | Redirect Button |
|-----|------|-----------------|
| `AERAdmin` | Full debug + redirect | Yes |
| `AQAdmin` | Full debug, view only | No |

Admin mode always shows the debug panel on every visit. Duplicate enforcement for AERAdmin happens only when **Redirect To Survey** is clicked.

## Logging

Logs are written to `logs/app-YYYY-MM-DD.log` with levels: DEBUG, INFO, WARNING, ERROR, CRITICAL.

Configure retention via `.env`:

```
LOG_RETENTION_DAYS=30
```

## Security

- PDO prepared statements (no SQL injection)
- Credentials in `.env` (not in source code)
- `.htaccess` blocks direct access to config, includes, and logs
- Survey ID validated as numeric only
- Admin keys compared with `hash_equals()` (timing-safe)

## Requirements

- PHP 8.1+
- MySQL 8.0+ or MariaDB 10.4+
- PDO MySQL extension
- `allow_url_fopen` enabled (for GEO API) or cURL alternative
- ipwhois.pro API key (paid plan for VPN/proxy/TOR data)

## LimeSurvey Integration

Replace your existing redirect chain:

```
Old: LimeSurvey → GetData.php → Redirect.php → Forsta
New: LimeSurvey → router.php?surveyid={SURVEY_ID} → Forsta
```

Set the LimeSurvey end URL to:

```
https://yourdomain.com/router.php?surveyid=250604
```

## License

Internal use — AER Panel V2
