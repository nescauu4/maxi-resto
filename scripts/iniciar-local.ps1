param([switch]$SoBaseDeDados)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$toolsPath = Join-Path $projectRoot '.tools'
$dbConfig = Join-Path $toolsPath 'mysql.ini'
$listener = Get-NetTCPConnection -LocalPort 3307 -State Listen -ErrorAction SilentlyContinue
if (!$listener) {
    Start-Process -FilePath (Join-Path $toolsPath 'mysql-8.4.13-winx64/bin/mysqld.exe') -ArgumentList ('"--defaults-file=' + $dbConfig + '"') -WindowStyle Hidden
    $ready = $false
    for ($attempt=0; $attempt -lt 30; $attempt++) {
        if (Get-NetTCPConnection -LocalPort 3307 -State Listen -ErrorAction SilentlyContinue) { $ready=$true; break }
        Start-Sleep -Milliseconds 500
    }
    if (!$ready) { throw 'MySQL nao arrancou. Consulte .tools/mysql-error.log.' }
}
if ($SoBaseDeDados) { Write-Host 'MySQL local disponivel em 127.0.0.1:3307.'; exit 0 }
$phpPath = Join-Path $toolsPath 'php/php.exe'
Push-Location (Join-Path $projectRoot 'restaurante-core')
try {
    Write-Host 'Aplicacao local em http://127.0.0.1:8000. Ctrl+C para parar a aplicacao.'
    & $phpPath artisan serve --host=127.0.0.1 --port=8000
} finally { Pop-Location }

