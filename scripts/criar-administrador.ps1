$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
& (Join-Path $PSScriptRoot 'iniciar-local.ps1') -SoBaseDeDados
Push-Location (Join-Path $projectRoot 'restaurante-core')
try {
    & (Join-Path $projectRoot '.tools/php/php.exe') artisan restaurant:admin
    if ($LASTEXITCODE -ne 0) { throw 'Administrador nao criado. Verifique a mensagem acima.' }
} finally { Pop-Location }
