# Build Hostinger deploy folder from project source.
# Output: deploy/hostinger/  (upload entire contents to public_html/survey-router/)

$ErrorActionPreference = 'Stop'

$root   = Split-Path -Parent $PSScriptRoot
$dest   = Join-Path $PSScriptRoot 'hostinger'

Write-Host "Building Hostinger deploy package..."
Write-Host "  Source: $root"
Write-Host "  Output: $dest"

if (Test-Path $dest) {
    Remove-Item -Path $dest -Recurse -Force
}

New-Item -ItemType Directory -Path $dest -Force | Out-Null

# Root entry points and config
$rootFiles = @(
    '.htaccess',
    '.env.example',
    'config.php',
    'router.php',
    'landing.php',
    'landing_report.php',
    'duplicates.php',
    'login.php',
    'logout.php',
    'reports.php',
    'verify_sguid.php',
    'health.php',
    'duplicate.php',
    'duplicate.html'
)

foreach ($file in $rootFiles) {
    Copy-Item (Join-Path $root $file) (Join-Path $dest $file)
}

# Assets
Copy-Item (Join-Path $root 'assets') (Join-Path $dest 'assets') -Recurse

# Includes
Copy-Item (Join-Path $root 'includes') (Join-Path $dest 'includes') -Recurse

# Views
Copy-Item (Join-Path $root 'views') (Join-Path $dest 'views') -Recurse

# Logs (writable on server; block HTTP access)
New-Item -ItemType Directory -Path (Join-Path $dest 'logs') -Force | Out-Null
Copy-Item (Join-Path $root 'logs\.htaccess') (Join-Path $dest 'logs\.htaccess')
New-Item -ItemType File -Path (Join-Path $dest 'logs\.gitkeep') -Force | Out-Null

# SQL migrations (import via phpMyAdmin — not served to web)
New-Item -ItemType Directory -Path (Join-Path $dest 'sql') -Force | Out-Null
Copy-Item (Join-Path $root 'schema.sql') (Join-Path $dest 'sql\schema.sql')
Copy-Item (Join-Path $root 'schema_migration_landing.sql') (Join-Path $dest 'sql\schema_migration_landing.sql')
@"
Require all denied
"@ | Set-Content -Path (Join-Path $dest 'sql\.htaccess') -Encoding UTF8

Copy-Item (Join-Path $PSScriptRoot 'DEPLOY.txt') (Join-Path $dest 'DEPLOY.txt')

Write-Host ""
Write-Host "Done. Upload everything inside:"
Write-Host "  deploy/hostinger/"
Write-Host "to Hostinger public_html/survey-router/ (or your subdomain folder)."
