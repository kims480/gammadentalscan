<#
 Updates the clinic PC to a newer release without touching its settings or data.
   .\update-clinic.ps1 -Release "D:\gamma-release" -AppDir "C:\gamma\app"
 -Release is the folder holding the new app files (same layout as the online site).
 Keep the clinic PC on the same release as the online server so database columns match on both sides.
#>
param([Parameter(Mandatory)][string]$Release, [Parameter(Mandatory)][string]$AppDir, [string]$Php = 'php')
$ErrorActionPreference = 'Stop'
if (-not (Test-Path (Join-Path $Release 'artisan'))) { throw "No app in $Release" }
Stop-ScheduledTask -TaskName 'GammaClinic-Web' -ErrorAction SilentlyContinue
Stop-ScheduledTask -TaskName 'GammaClinic-Scheduler' -ErrorAction SilentlyContinue
robocopy $Release $AppDir /E /XF .env /XD storage .git node_modules /R:1 /W:1 /NFL /NDL | Out-Null
Push-Location $AppDir
try {
    & $Php artisan migrate --force
    & $Php artisan config:clear
    & $Php artisan view:clear
    & $Php artisan sync:status
} finally { Pop-Location }
Start-ScheduledTask -TaskName 'GammaClinic-Web'
Write-Host 'Updated.'
