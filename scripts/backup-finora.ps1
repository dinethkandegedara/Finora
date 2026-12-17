# Finora Automated Backup Script (MySQL + Private Document Storage)
param(
    [string]$BackupDir = ".\backups",
    [string]$DbName = "finora",
    [string]$DbUser = "root"
)

$timestamp = Get-Date -Format "yyyyMMdd-HHmmss"
$target = Join-Path $BackupDir "finora-$timestamp"
New-Item -ItemType Directory -Force -Path $target | Out-Null

$sqlFile = Join-Path $target "$DbName.sql"
& mysqldump -u $DbUser $DbName --single-transaction --routines --triggers | Out-File -FilePath $sqlFile -Encoding utf8

$privateStorage = ".\backend\storage\app\private"
if (Test-Path $privateStorage) {
    Compress-Archive -Path "$privateStorage\*" -DestinationPath (Join-Path $target "private-storage.zip") -Force
}

$hash = (Get-FileHash -Path $sqlFile -Algorithm SHA256).Hash
$hash | Out-File -FilePath (Join-Path $target "SHA256SUMS.txt") -Encoding ascii
Write-Host "Finora backup completed at $target (SQL SHA-256: $hash)"
