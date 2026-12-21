# OPS-A: agenda as copias automaticas no Agendador de Tarefas do Windows: a cada 15 minutos corre
# "php artisan copia:automatica" (copia completa diaria, copia incremental e rotacao), sem janela.
# Executar no PowerShell como administrador. -Remover apaga a tarefa.
param([switch]$Remover)
$ErrorActionPreference = 'Stop'
$taskName = 'Restaurante - copias de seguranca'
$identity = [Security.Principal.WindowsIdentity]::GetCurrent()
if (!(New-Object Security.Principal.WindowsPrincipal($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Abra o PowerShell como administrador para agendar as copias.'
}
if ($Remover) {
    Unregister-ScheduledTask -TaskName $taskName -Confirm:$false
    Write-Host 'Tarefa de copias removida.'
    exit 0
}
$projectRoot = Split-Path -Parent $PSScriptRoot
$appPath = Join-Path $projectRoot 'restaurante-core'
$phpPath = Join-Path $projectRoot '.tools/php/php.exe'
$logPath = Join-Path $appPath 'storage/logs/copias.log'
$action = New-ScheduledTaskAction -Execute 'cmd.exe' -Argument ('/c ""' + $phpPath + '" artisan copia:automatica >> "' + $logPath + '" 2>&1"') -WorkingDirectory $appPath
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 15)
$settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable -ExecutionTimeLimit (New-TimeSpan -Hours 3) -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
# S4U: corre mesmo sem sessao aberta e sem janela. Nao tem acesso a pastas de rede; para uma partilha de rede,
# altere a tarefa no Agendador para "Executar estando o utilizador ligado ou nao" com a palavra-passe da conta.
$principal = New-ScheduledTaskPrincipal -UserId $identity.Name -LogonType S4U -RunLevel Limited
Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Force | Out-Null
Write-Host "Tarefa '$taskName' agendada a cada 15 minutos. Registo em storage\logs\copias.log."
Write-Host 'O MySQL tem de estar a correr (scripts\iniciar-local.ps1). Confirme o estado no ADM > Diagnostico.'
