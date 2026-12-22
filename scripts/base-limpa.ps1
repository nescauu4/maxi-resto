# DEC-026: apaga os dados do ensaio, depois de uma copia verificada, para comecar a operacao real.
# Pede o administrador, a palavra-passe e uma confirmacao escrita. Uso: scripts\base-limpa.ps1
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
& (Join-Path $PSScriptRoot 'iniciar-local.ps1') -SoBaseDeDados
Push-Location (Join-Path $projectRoot 'restaurante-core')
try {
    & (Join-Path $projectRoot '.tools/php/php.exe') artisan base:limpar
    if ($LASTEXITCODE -ne 0) { throw 'A base nao foi limpa. Verifique a mensagem acima.' }
} finally { Pop-Location }
