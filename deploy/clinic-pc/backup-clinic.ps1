<# Nightly backup of the clinic PC: database dump + scan files. Schedule it with Task Scheduler (e.g. 02:00). #>
param(
    [Parameter(Mandatory)][string]$Target,                       # e.g. E:\GammaBackups (another disk or a NAS)
    [string]$MysqlBin = 'C:\xampp\mysql\bin',
    [string]$Database = 'gammadentalscan_clinic',
    [string]$DbUser = 'root', [string]$DbPassword = '',
    [string]$FilesPath = 'D:\GammaFiles',
    [int]$KeepDays = 30
)
$ErrorActionPreference = 'Stop'
$stamp = Get-Date -Format 'yyyyMMdd-HHmm'
$dir = Join-Path $Target $stamp
New-Item -ItemType Directory -Force -Path $dir | Out-Null
$pw = if ($DbPassword) { "-p$DbPassword" } else { '' }
$sql = Join-Path $dir "$Database.sql"
cmd /c "`"$(Join-Path $MysqlBin 'mysqldump.exe')`" -u $DbUser $pw --single-transaction --routines --triggers $Database > `"$sql`""
if ($LASTEXITCODE -ne 0) { throw 'mysqldump failed.' }
robocopy $FilesPath (Join-Path $dir 'files') /MIR /R:1 /W:1 /NFL /NDL /NJH /NJS | Out-Null
Get-ChildItem $Target -Directory | Where-Object { $_.CreationTime -lt (Get-Date).AddDays(-$KeepDays) } | Remove-Item -Recurse -Force
Write-Host "Backup written to $dir"
