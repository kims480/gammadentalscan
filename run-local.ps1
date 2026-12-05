<#
  Gamma Dental Scan - run the Laravel 12 version on your own PC.

  Uses portable PHP 8.2 + Node 16 from "D:\Web Developing\tools" (override with $env:GDS_TOOLS),
  so it does not touch XAMPP (PHP 7.4) or Valet.

  Usage (PowerShell, from this folder):
    .\run-local.ps1                 build assets, migrate, start on http://127.0.0.1:8000
    .\run-local.ps1 -SkipBuild      reuse the last asset build (fast restart)
    .\run-local.ps1 -Watch          also rebuild assets automatically while you edit Vue/Sass files
    .\run-local.ps1 -NoMigrate      do not run database migrations
    .\run-local.ps1 -Port 8080      use another port
    .\run-local.ps1 -DbName gds_test  use (and create) a separate MySQL database instead of the one in .env

  Requirements: MySQL running (XAMPP control panel -> MySQL Start). Stop with Ctrl+C.
#>
param(
    [int]$Port = 8000,
    [switch]$SkipBuild,
    [switch]$Watch,
    [switch]$NoMigrate,
    [switch]$NoBrowser,
    [string]$DbName = ''
)
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
Set-Location $root

$tools = if ($env:GDS_TOOLS) { $env:GDS_TOOLS } else { 'D:\Web Developing\tools' }
$php = Join-Path $tools 'php82\bin\php.exe'
$nodeDir = Join-Path $tools 'node16'
$composer = Join-Path $tools 'composer.phar'
foreach ($p in @($php, (Join-Path $nodeDir 'node.exe'), $composer)) {
    if (-not (Test-Path $p)) { throw "Missing tool: $p  (expected portable PHP 8.2, Node 16 and composer.phar in $tools)" }
}
$env:PATH = "$nodeDir;$env:PATH"
$url = "http://127.0.0.1:$Port"

# --- .env ---------------------------------------------------------------------------------
if (-not (Test-Path '.env')) {
    $source = Join-Path (Split-Path $root -Parent) 'gammadentalscan\.env'
    if (Test-Path $source) { Copy-Item $source '.env'; Write-Host "Copied .env from $source" }
    else { Copy-Item '.env.example' '.env'; Write-Host 'Created .env from .env.example - set your DB_* values in it' -ForegroundColor Yellow }
}
$envMap = @{}
Get-Content '.env' | ForEach-Object { if ($_ -match '^\s*([A-Z0-9_]+)\s*=\s*"?([^"#]*)"?') { $envMap[$Matches[1]] = $Matches[2].Trim() } }

# --- dependencies ---------------------------------------------------------------------------
if (-not (Test-Path 'vendor\autoload.php')) {
    Write-Host '== composer install' -ForegroundColor Cyan
    & $php -d memory_limit=-1 $composer install --no-interaction
}
if (-not (Test-Path 'node_modules\.bin')) {
    Write-Host '== npm ci (first run takes several minutes)' -ForegroundColor Cyan
    & npm ci --legacy-peer-deps --no-audit --no-fund
}

# --- environment for this run (process variables win over .env) -----------------------------
$env:APP_URL = $url
$env:ASSET_URL = $url
$env:SANCTUM_STATEFUL_DOMAINS = "localhost,127.0.0.1,localhost:$Port,127.0.0.1:$Port"
if ($DbName) {
    $env:DB_DATABASE = $DbName
    $env:GDS_PDO_HOST = $envMap['DB_HOST']; $env:GDS_PDO_PORT = $envMap['DB_PORT']
    $env:GDS_PDO_USER = $envMap['DB_USERNAME']; $env:GDS_PDO_PASS = $envMap['DB_PASSWORD']; $env:GDS_PDO_DB = $DbName
    $createFile = Join-Path $env:TEMP 'gds_createdb.php'
    Set-Content -Path $createFile -Encoding ASCII -Value @'
<?php
$p = new PDO('mysql:host=' . getenv('GDS_PDO_HOST') . ';port=' . getenv('GDS_PDO_PORT'), getenv('GDS_PDO_USER'), getenv('GDS_PDO_PASS'));
$p->exec('CREATE DATABASE IF NOT EXISTS `' . getenv('GDS_PDO_DB') . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
echo 'database ready: ' . getenv('GDS_PDO_DB');
'@
    & $php $createFile
    Remove-Item $createFile -ErrorAction SilentlyContinue
    Write-Host ''
}

# --- assets: build for LOCAL urls (relative /api, local dashboard url) ----------------------
if (-not $SkipBuild) {
    Write-Host '== building assets (webpack)' -ForegroundColor Cyan
    foreach ($v in 'MIX_APP_API_BASEURL', 'MIX_APP_API_PORT', 'MIX_APP_API_MYFULLBASEURL', 'MIX_APP_API_MYAPIBASEURL') { Remove-Item "Env:$v" -ErrorAction SilentlyContinue }
    $env:MIX_APP_DASHBOARD_URL = "$url/dashboard"
    & npm run development
    if ($LASTEXITCODE -ne 0) { throw 'Asset build failed - see the errors above.' }
}

# --- database + caches ----------------------------------------------------------------------
if (-not $NoMigrate) {
    Write-Host '== migrate' -ForegroundColor Cyan
    & $php artisan migrate --force
    if ($LASTEXITCODE -ne 0) { Write-Host 'Migration failed - is MySQL running (XAMPP)? Continuing anyway.' -ForegroundColor Yellow }
}
& $php artisan optimize:clear | Out-Null
if (-not (Test-Path 'public\storage')) { try { & $php artisan storage:link | Out-Null } catch { } }

# --- serve ------------------------------------------------------------------------------------
if ($Watch) {
    Start-Process powershell -ArgumentList '-NoExit', '-Command', "Set-Location '$root'; `$env:PATH='$nodeDir;'+`$env:PATH; `$env:MIX_APP_DASHBOARD_URL='$url/dashboard'; npm run watch"
}
Write-Host ''
Write-Host "Gamma Dental Scan (Laravel 12 / PHP 8.2) is running:" -ForegroundColor Green
Write-Host "  Website   $url/"
Write-Host "  Dashboard $url/dashboard"
Write-Host '  Stop with Ctrl+C.'
Write-Host ''
if (-not $NoBrowser) { Start-Process "$url/" }
& $php -S "127.0.0.1:$Port" -t public
