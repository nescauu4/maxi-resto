$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
& (Join-Path $PSScriptRoot 'iniciar-local.ps1') -SoBaseDeDados
Push-Location (Join-Path $projectRoot 'restaurante-core')
try {
    & (Join-Path $projectRoot '.tools/php/php.exe') artisan config:clear
    & (Join-Path $projectRoot '.tools/php/php.exe') artisan test
    if ($LASTEXITCODE -ne 0) { throw 'Testes falharam.' }
    & npm.cmd run build
    if ($LASTEXITCODE -ne 0) { throw 'Compilação falhou.' }
} finally { Pop-Location }

