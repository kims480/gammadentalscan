<#
 Installs the offline clinic server on a Windows PC (Ph3).
 Run in an elevated PowerShell:
   .\install-clinic.ps1 -Branch HEL -Secret "<SYNC_SECRET>" -SeedDump "D:\seed.sql" -AppDir "C:\gamma\app"
 Needs: PHP 8.2 on PATH (or -Php), MySQL/MariaDB running (XAMPP is fine; -MysqlBin points at its bin folder).
 Add -WhatIf to see every step without changing anything.
#>
[CmdletBinding(SupportsShouldProcess = $true)]
param(
    [Parameter(Mandatory)][ValidateSet('NSR', 'HEL', 'MOH')][string]$Branch,
    [Parameter(Mandatory)][string]$Secret,
    [Parameter(Mandatory)][string]$SeedDump,
    [Parameter(Mandatory)][string]$AppDir,
    [string]$RemoteUrl = 'https://gamma-dental-scan.dandywaves.com',
    [string]$Php = 'php',
    [string]$MysqlBin = 'C:\xampp\mysql\bin',
    [string]$Database = 'gammadentalscan_clinic',
    [string]$DbUser = 'root',
    [string]$DbPassword = '',
    [string]$FilesPath = 'D:\GammaFiles',
    [int]$Port = 8080
)
$ErrorActionPreference = 'Stop'
function Step($t) { Write-Host "`n== $t" -ForegroundColor Green }

Step 'Checking the PC'
if ($Secret.Length -lt 32) { throw 'SYNC_SECRET must be at least 32 characters (use the same value as on the online server).' }
if (-not (Test-Path $SeedDump)) { throw "Seed dump not found: $SeedDump" }
if (-not (Test-Path (Join-Path $AppDir 'artisan'))) { throw "No Laravel app in $AppDir (copy the release there first)." }
$ver = & $Php -r 'echo PHP_VERSION;'
if ([version]($ver -replace '[^\d.].*$', '') -lt [version]'8.2') { throw "PHP 8.2 or newer is required (found $ver)." }
$mysql = Join-Path $MysqlBin 'mysql.exe'
if (-not (Test-Path $mysql)) { throw "mysql.exe not found in $MysqlBin (use -MysqlBin)." }
$ip = (Get-NetIPAddress -AddressFamily IPv4 | Where-Object { $_.IPAddress -notmatch '^(127|169)\.' -and $_.PrefixOrigin -ne 'WellKnown' } | Select-Object -First 1).IPAddress
if (-not $ip) { $ip = '127.0.0.1' }
Write-Host "PHP $ver, address staff will use: http://${ip}:$Port"

$pw = if ($DbPassword) { "-p$DbPassword" } else { '' }
Step "Creating database $Database and loading the seed dump"
if ($PSCmdlet.ShouldProcess($Database, 'create and import')) {
    & $mysql -u $DbUser $pw -e "DROP DATABASE IF EXISTS ``$Database``; CREATE DATABASE ``$Database`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    cmd /c "`"$mysql`" -u $DbUser $pw $Database < `"$SeedDump`""
    if ($LASTEXITCODE -ne 0) { throw 'Importing the seed dump failed.' }
}

Step 'Writing .env'
$envFile = Join-Path $AppDir '.env'
$tpl = Get-Content (Join-Path $PSScriptRoot 'clinic.env.example') -Raw
$tpl = $tpl.Replace('<this-pc-ip>:8080', "${ip}:$Port").Replace('<NSR|HEL|MOH>', $Branch).Replace('<same value as on the online server>', $Secret)
$tpl = $tpl -replace '(?m)^SYNC_REMOTE_URL=.*$', "SYNC_REMOTE_URL=$RemoteUrl"
$tpl = $tpl -replace '(?m)^DB_DATABASE=.*$', "DB_DATABASE=$Database" -replace '(?m)^DB_USERNAME=.*$', "DB_USERNAME=$DbUser" -replace '(?m)^DB_PASSWORD=.*$', "DB_PASSWORD=$DbPassword"
$tpl = $tpl -replace '(?m)^SCAN_FILES_PATH=.*$', "SCAN_FILES_PATH=$($FilesPath -replace '\\', '/')"
if ($PSCmdlet.ShouldProcess($envFile, 'write')) {
    if (Test-Path $envFile) { Copy-Item $envFile "$envFile.bak-$(Get-Date -Format yyyyMMddHHmmss)" }
    Set-Content -Path $envFile -Value $tpl -Encoding UTF8
    New-Item -ItemType Directory -Force -Path $FilesPath | Out-Null
}

Step 'Preparing the app'
Push-Location $AppDir
try {
    if ($PSCmdlet.ShouldProcess('artisan', 'key, migrate, init, storage link')) {
        & $Php artisan key:generate --force
        & $Php artisan migrate --force
        & $Php artisan sync:init-clinic --branch=$Branch
        & $Php artisan storage:link 2>$null
        & $Php artisan config:clear
        & $Php artisan sync:status
    }
} finally { Pop-Location }

Step 'Registering Windows tasks (start at boot, scheduler every minute)'
$phpExe = (Get-Command $Php).Source
$web = New-ScheduledTaskAction -Execute $phpExe -Argument "artisan serve --host=0.0.0.0 --port=$Port" -WorkingDirectory $AppDir
$sch = New-ScheduledTaskAction -Execute $phpExe -Argument 'artisan schedule:run' -WorkingDirectory $AppDir
$boot = New-ScheduledTaskTrigger -AtStartup
$min = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 1)
$set = New-ScheduledTaskSettingsSet -StartWhenAvailable -RestartCount 99 -RestartInterval (New-TimeSpan -Minutes 1) -ExecutionTimeLimit ([TimeSpan]::Zero) -MultipleInstances IgnoreNew
if ($PSCmdlet.ShouldProcess('Task Scheduler', 'register GammaClinic-Web and GammaClinic-Scheduler')) {
    [Environment]::SetEnvironmentVariable('PHP_CLI_SERVER_WORKERS', '4', 'Machine')   # several requests at once
    Register-ScheduledTask -TaskName 'GammaClinic-Web' -Action $web -Trigger $boot -Settings $set -User 'SYSTEM' -RunLevel Highest -Force | Out-Null
    Register-ScheduledTask -TaskName 'GammaClinic-Scheduler' -Action $sch -Trigger $min -Settings $set -User 'SYSTEM' -RunLevel Highest -Force | Out-Null
    if (-not (Get-NetFirewallRule -DisplayName 'Gamma Clinic' -ErrorAction SilentlyContinue)) {
        New-NetFirewallRule -DisplayName 'Gamma Clinic' -Direction Inbound -Protocol TCP -LocalPort $Port -Profile Private,Domain -Action Allow | Out-Null
    }
    Start-ScheduledTask -TaskName 'GammaClinic-Web'
}
Write-Host "`nDone. Staff open  http://${ip}:$Port  (install it as an app from the browser menu)." -ForegroundColor Green
Write-Host 'Check sync any time:  php artisan sync:status   (from the app folder)'
