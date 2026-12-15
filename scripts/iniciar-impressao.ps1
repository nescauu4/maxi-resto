# DEV-A: servico local de impressao. Envia as copias em fila para as impressoras configuradas no ADM.
# Abrir numa janela propria depois de iniciar-local.ps1 (o MySQL tem de estar a correr). Ctrl+C para parar.
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$phpPath = Join-Path $projectRoot '.tools/php/php.exe'
if (!(Get-NetTCPConnection -LocalPort 3307 -State Listen -ErrorAction SilentlyContinue)) {
    throw 'O MySQL local nao esta a correr. Execute primeiro scripts\iniciar-local.ps1.'
}
Push-Location (Join-Path $projectRoot 'restaurante-core')
try {
    & $phpPath artisan impressao:agente
} finally { Pop-Location }
