# OPS-A: prepara as copias de seguranca. Cria o utilizador MySQL das copias e grava as credenciais so no .env.
# Uso: scripts\preparar-copias.ps1            (servidor)
#      scripts\preparar-copias.ps1 -Testes    (tambem permite correr os testes de copias neste computador)
param([switch]$Testes)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$phpPath = Join-Path $projectRoot '.tools/php/php.exe'
if (!(Get-NetTCPConnection -LocalPort 3307 -State Listen -ErrorAction SilentlyContinue)) {
    throw 'O MySQL local nao esta a correr. Execute primeiro scripts\iniciar-local.ps1 -SoBaseDeDados.'
}
$arguments = @((Join-Path $PSScriptRoot 'configurar-copias.php'))
if ($Testes) { $arguments += '--testes' }
& $phpPath @arguments
if ($LASTEXITCODE -ne 0) { throw 'Falhou a preparacao das copias.' }
Write-Host 'Seguinte: escolha a pasta (BACKUP_PATH no .env, de preferencia um disco externo), faca a primeira copia com'
Write-Host '  ..\.tools\php\php.exe artisan copia:criar   (dentro de restaurante-core)'
Write-Host 'e agende as copias automaticas com scripts\agendar-copias.ps1 (PowerShell como administrador).'
