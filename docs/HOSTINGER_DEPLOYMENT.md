# Hostinger Deployment Guide

Step-by-step guide to deploy the AER Survey Panel Router on Hostinger shared hosting.

## Prerequisites

- Hostinger shared hosting plan with PHP 8.1+
- MySQL database created in hPanel
- ipwhois.pro API key ([ipwhois.pro](https://ipwhois.pro))
- Domain or subdomain pointed to Hostinger

---

## Step 1: Create MySQL Database

1. Log in to **Hostinger hPanel**
2. Go to **Websites** → select your site → **Databases** → **MySQL Databases**
3. Create a new database (e.g. `u123456789_survey`)
4. Create a database user with a strong password
5. Assign the user to the database with **All Privileges**
6. Note these values:
   - Database name
   - Database username
   - Database password
   - Host (usually `localhost`)

---

## Step 2: Import Database Schema

1. In hPanel, open **phpMyAdmin**
2. Select your database from the left panel
3. Click the **Import** tab
4. Choose `schema.sql` from this project
5. Click **Go** / **Import**
6. Verify these tables were created:
   - `respondents`
   - `survey_participation`
   - `duplicate_attempts`
   - `ip_cache`

---

## Step 3: Upload Project Files

### Option A: File Manager (recommended for first deploy)

1. In hPanel, open **File Manager**
2. Navigate to `public_html` (or your subdomain folder)
3. Upload the entire project as a ZIP, then extract it
4. Ensure this structure exists in `public_html`:

```
public_html/
├── .env
├── .htaccess
├── config.php
├── router.php
├── duplicate.html
├── includes/
├── views/
└── logs/
```

### Option B: FTP

1. In hPanel, go to **FTP Accounts** and note credentials
2. Connect with FileZilla or similar
3. Upload all files to `public_html`

---

## Step 4: Configure Environment

1. Copy `.env.example` to `.env` in the project root
2. Edit `.env` with your Hostinger database credentials:

```env
DB_HOST=localhost
DB_PORT=3306
DB_NAME=u123456789_survey
DB_USER=u123456789_admin
DB_PASS=YourStrongPasswordHere

IPWHOIS_API_KEY=your_ipwhois_pro_api_key

ADMIN_KEY_AER=AERAdmin
ADMIN_KEY_AQ=AQAdmin

APP_ENV=production
APP_DEBUG=false
GEO_CACHE_TTL_HOURS=24
LOG_RETENTION_DAYS=30
```

3. **Change admin keys in production** to unique secret values

---

## Step 5: Set File Permissions

In File Manager or via FTP, set permissions:

| Path | Permission | Reason |
|------|------------|--------|
| `logs/` | **755** or **775** | PHP must write daily log files |
| `.env` | **640** | Restrict credential access |
| All other files | **644** | Standard read access |
| All directories | **755** | Standard directory access |

On Hostinger File Manager: right-click → **Permissions**.

---

## Step 6: Verify PHP Version

1. In hPanel, go to **Advanced** → **PHP Configuration**
2. Select **PHP 8.1** or **PHP 8.2**
3. Ensure these extensions are enabled:
   - `pdo_mysql`
   - `json`
   - `openssl`
4. Confirm `allow_url_fopen` is **On** (needed for GEO API calls)

---

## Step 7: Test the Deployment

### Test 1: Router (normal mode)

Open in browser:

```
https://yourdomain.com/router.php?surveyid=250604
```

Expected: redirect to Forsta survey URL.

### Test 2: Admin debug

```
https://yourdomain.com/router.php?surveyid=250604&admin=AERAdmin
```

Expected: admin debug panel with respondent data and redirect button.

### Test 3: Duplicate detection

Visit the same survey URL twice from the same IP/network.

Expected on second visit: redirect to `duplicate.html?surveyid=250604`.

### Test 4: Invalid survey ID

```
https://yourdomain.com/router.php?surveyid=abc
```

Expected: error page (400).

### Test 5: Logs

Check `logs/app-YYYY-MM-DD.log` for INFO entries confirming requests are logged.

---

## Step 8: LimeSurvey Integration

In LimeSurvey, update the survey end URL / redirect to:

```
https://yourdomain.com/router.php?surveyid=250604
```

Replace `250604` with your actual survey/project ID for each study.

Remove or disable the old chain:

- `GetData.php`
- `Redirect.php`

---

## Step 9: Configure Survey Rules (optional)

Edit `includes/survey_rules.php` on the server to set per-survey country lists:

```php
'250604' => [
    'allowed_countries' => 'GB,DE,ES,IT,GR,PL,RO,DK,NO,SE,FI',
    'extra_parameters'  => null,
],
```

Surveys not listed default to **US only**. Admin access is **India only** (configurable in `config.php`).

---

## Troubleshooting

### Blank page or 500 error

1. Set `APP_DEBUG=true` temporarily in `.env`
2. Check `logs/app-*.log` for errors
3. Verify database credentials in `.env`
4. Confirm `schema.sql` was imported successfully

### GEO data not loading

1. Verify `IPWHOIS_API_KEY` in `.env`
2. Confirm `allow_url_fopen` is enabled in PHP settings
3. Check logs for "GEO API request failed"
4. Test API manually:
   ```
   https://ipwhois.pro/8.8.8.8?key=YOUR_KEY
   ```

### Logs not writing

1. Ensure `logs/` directory exists and is writable (755/775)
2. Create `logs/` manually if missing
3. Check Hostinger error log in hPanel → **Logs**

### Duplicate page shows "—" for Reference ID

Ensure redirect includes survey ID:

```
duplicate.html?surveyid=250604
```

The router handles this automatically.

### Wrong IP detected

If behind Cloudflare or a proxy, the router checks:

1. `HTTP_CF_CONNECTING_IP`
2. `HTTP_X_FORWARDED_FOR`
3. `HTTP_X_REAL_IP`
4. `REMOTE_ADDR`

Hostinger typically sets `REMOTE_ADDR` correctly for direct visitors.

---

## Production Checklist

- [ ] Database imported and tables verified
- [ ] `.env` configured with production credentials
- [ ] Admin keys changed from defaults
- [ ] `APP_DEBUG=false`
- [ ] `logs/` directory writable
- [ ] `.htaccess` active (blocks config/includes/logs)
- [ ] PHP 8.1+ selected in hPanel
- [ ] Router redirect tested end-to-end
- [ ] Duplicate detection tested
- [ ] Admin debug modes tested
- [ ] LimeSurvey redirect URL updated
- [ ] Old PHP redirect files removed or disabled

---

## Subdomain Deployment

To run on a subdomain (e.g. `router.yourdomain.com`):

1. In hPanel → **Domains** → **Subdomains**, create subdomain
2. Set document root to a folder (e.g. `public_html/router`)
3. Upload project files to that folder
4. Use `https://router.yourdomain.com/router.php?surveyid=250604`

---

## Support

Review application logs at `logs/app-YYYY-MM-DD.log` for detailed error context. Enable `APP_DEBUG=true` only temporarily during troubleshooting — never leave it on in production.
