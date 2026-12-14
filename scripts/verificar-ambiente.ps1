$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$toolsPath = Join-Path $projectRoot '.tools'
$missing = [System.Collections.Generic.List[string]]::new()
$php = Join-Path $toolsPath 'php/php.exe'
$checks = @(
    @{ Name='PHP'; Command=$php; Arguments=@('--version') },
    @{ Name='Composer'; Command=$php; Arguments=@((Join-Path $toolsPath 'composer.phar'),'--version') },
    @{ Name='MySQL'; Command=(Join-Path $toolsPath 'mysql-8.4.13-winx64/bin/mysql.exe'); Arguments=@('--version') },
    @{ Name='Node.js'; Command='node'; Arguments=@('--version') },
    @{ Name='npm'; Command='npm.cmd'; Arguments=@('--version') },
    @{ Name='Git'; Command='git'; Arguments=@('--version') }
)
foreach ($check in $checks) {
    $command = Get-Command $check.Command -ErrorAction SilentlyContinue
    if (!$command) { $missing.Add($check.Name); Write-Output ('[FALTA] '+$check.Name); continue }
    $arguments=$check.Arguments
    try {
        $ErrorActionPreference='Continue'
        $version=@(& $command.Source @arguments 2>&1)
        $exitCode=$LASTEXITCODE
    } finally { $ErrorActionPreference='Stop' }
    if ($exitCode -ne 0) { $missing.Add($check.Name); continue }
    Write-Output ('[OK] '+$check.Name+': '+($version | Select-Object -First 1))
}
if (Test-Path $php) {
    $extensions=@(& $php -m)
    foreach ($ext in @('ctype','curl','dom','fileinfo','filter','hash','mbstring','openssl','pcre','PDO','pdo_mysql','session','tokenizer','xml')) {
        if ($extensions -notcontains $ext) { $missing.Add('PHP extension: '+$ext) }
    }
}
Write-Output 'Diagnostico de ferramentas; funcionalidades verificadas por scripts/testar.ps1.'
if ($missing.Count) { Write-Output ('Pendente: '+($missing -join ', ')); exit 1 }
exit 0

