# Ambiente de desenvolvimento Windows x64. Nao e instalador de producao.
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$toolsPath = Join-Path $projectRoot '.tools'
New-Item -ItemType Directory -Force $toolsPath | Out-Null
function Download-Verified([string]$Url,[string]$Path,[string]$Algorithm,[string]$Expected) {
    if (!(Test-Path -LiteralPath $Path)) {
        & curl.exe -fLsS --retry 2 $Url -o $Path
        if ($LASTEXITCODE -ne 0) { throw "Download falhou: $Url" }
    }
    if ((Get-FileHash -LiteralPath $Path -Algorithm $Algorithm).Hash.ToLowerInvariant() -ne $Expected) { throw "Checksum invalido: $Path" }
}
$phpPath = Join-Path $toolsPath 'php/php.exe'
if (!(Test-Path $phpPath)) {
    Download-Verified 'https://windows.php.net/downloads/releases/php-8.4.28-nts-Win32-vs17-x64.zip' (Join-Path $toolsPath 'php.zip') 'SHA256' 'c1f9280588b7b6ad7b518969022f0b0175f106fab9d0639ad0e4ce7cd47ac1ed'
    Expand-Archive -LiteralPath (Join-Path $toolsPath 'php.zip') -DestinationPath (Join-Path $toolsPath 'php') -Force
}
$portable = $toolsPath.Replace('\','/')
if (!(Test-Path (Join-Path $toolsPath 'cacert.pem'))) {
    & curl.exe -fLsS https://curl.se/ca/cacert.pem -o (Join-Path $toolsPath 'cacert.pem')
    if ($LASTEXITCODE -ne 0) { throw 'Download de certificados falhou.' }
}
$ini = Get-Content (Join-Path $toolsPath 'php/php.ini-development') -Raw
$ini = $ini.Replace(';extension_dir = "ext"', ('extension_dir = "' + $portable + '/php/ext"'))
foreach ($ext in @('curl','fileinfo','mbstring','openssl','pdo_mysql','mysqli','zip','intl','sodium')) { $ini = $ini.Replace(';extension=' + $ext,'extension=' + $ext) }
$ini += [Environment]::NewLine + ('curl.cainfo="' + $portable + '/cacert.pem"') + [Environment]::NewLine + ('openssl.cafile="' + $portable + '/cacert.pem"') + [Environment]::NewLine + 'date.timezone=UTC' + [Environment]::NewLine + 'zend.exception_ignore_args=On' + [Environment]::NewLine + 'upload_max_filesize=64M' + [Environment]::NewLine + 'post_max_size=70M'
[IO.File]::WriteAllText((Join-Path $toolsPath 'php/php.ini'),$ini)
$env:PATH = (Join-Path $toolsPath 'php') + ';' + $env:PATH
$composerPath = Join-Path $toolsPath 'composer.phar'
if (!(Test-Path $composerPath)) {
    & curl.exe -fLsS https://getcomposer.org/installer -o (Join-Path $toolsPath 'composer-setup.php')
    if ($LASTEXITCODE -ne 0) { throw 'Download Composer falhou.' }
    & curl.exe -fLsS https://composer.github.io/installer.sig -o (Join-Path $toolsPath 'composer-setup.sig')
    if ($LASTEXITCODE -ne 0) { throw 'Download assinatura falhou.' }
    $expected = (Get-Content (Join-Path $toolsPath 'composer-setup.sig') -Raw).Trim()
    if ((Get-FileHash (Join-Path $toolsPath 'composer-setup.php') -Algorithm SHA384).Hash.ToLowerInvariant() -ne $expected) { throw 'Assinatura Composer invalida.' }
    & $phpPath (Join-Path $toolsPath 'composer-setup.php') "--install-dir=$toolsPath" --filename=composer.phar --version=2.11.4
    if ($LASTEXITCODE -ne 0) { throw 'Instalacao Composer falhou.' }
}
$mysqld = Join-Path $toolsPath 'mysql-8.4.13-winx64/bin/mysqld.exe'
if (!(Test-Path $mysqld)) {
    Download-Verified 'https://cdn.mysql.com/Downloads/MySQL-8.4/mysql-8.4.13-winx64.zip' (Join-Path $toolsPath 'mysql.zip') 'MD5' '7b94489d5524dea9b27097068bea25a8'
    & tar.exe -xf (Join-Path $toolsPath 'mysql.zip') -C $toolsPath
    if ($LASTEXITCODE -ne 0) { throw 'Extracao MySQL falhou.' }
}
$configPath = Join-Path $toolsPath 'mysql.ini'
if (!(Test-Path $configPath)) {
    @"
[mysqld]
basedir=$portable/mysql-8.4.13-winx64
datadir=$portable/mysql-data
port=3307
bind-address=127.0.0.1
mysqlx=0
character-set-server=utf8mb4
collation-server=utf8mb4_unicode_ci
default-time-zone=+00:00
log-error=$portable/mysql-error.log
"@ | Set-Content -LiteralPath $configPath
}
if (!(Test-Path (Join-Path $toolsPath 'mysql-data'))) {
    if (Get-NetTCPConnection -LocalPort 3307 -State Listen -ErrorAction SilentlyContinue) { throw 'Porta 3307 ocupada; nenhuma base foi criada.' }
    & $phpPath (Join-Path $PSScriptRoot 'configurar-local.php')
    if ($LASTEXITCODE -ne 0) { throw 'Configuracao privada falhou.' }
    & $mysqld "--defaults-file=$configPath" --initialize-insecure
    if ($LASTEXITCODE -ne 0) { throw 'Inicializacao MySQL falhou.' }
    $initPath = Join-Path $toolsPath 'mysql-init.sql'
    Start-Process -FilePath $mysqld -ArgumentList @('"--defaults-file=' + $configPath + '"','"--init-file=' + $initPath + '"') -WindowStyle Hidden
    $ready=$false
    for ($attempt=0; $attempt -lt 30; $attempt++) {
        if (Get-NetTCPConnection -LocalPort 3307 -State Listen -ErrorAction SilentlyContinue) { $ready=$true; break }
        Start-Sleep -Milliseconds 500
    }
    if (!$ready) { throw 'MySQL nao arrancou. Consultar .tools/mysql-error.log; nao apagar os dados.' }
} else {
    if (!(Test-Path (Join-Path $projectRoot 'restaurante-core/.env')) -or !(Test-Path (Join-Path $projectRoot 'restaurante-core/.env.testing'))) { throw 'Base existente sem configuracao completa. Restaurar os ficheiros privados; nao reinicializar.' }
    & (Join-Path $PSScriptRoot 'iniciar-local.ps1') -SoBaseDeDados
}
Push-Location (Join-Path $projectRoot 'restaurante-core')
try {
    & $phpPath $composerPath install --no-interaction --prefer-dist
    if ($LASTEXITCODE -ne 0) { throw 'Composer falhou.' }
    & $phpPath artisan migrate --force
    if ($LASTEXITCODE -ne 0) { throw 'Migrations falharam.' }
    & $phpPath artisan db:seed --force
    if ($LASTEXITCODE -ne 0) { throw 'Seed falhou.' }
    & npm.cmd ci --ignore-scripts
    if ($LASTEXITCODE -ne 0) { throw 'npm falhou.' }
    & npm.cmd run build
    if ($LASTEXITCODE -ne 0) { throw 'Build falhou.' }
} finally { Pop-Location }
$initPath = Join-Path $toolsPath 'mysql-init.sql'
if (Test-Path -LiteralPath $initPath) { Remove-Item -LiteralPath $initPath }
Write-Host 'Ambiente local pronto. Crie o primeiro administrador pelo comando restaurant:admin.'

