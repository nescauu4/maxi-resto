<?php
// OPS-A: cria ou atualiza o utilizador MySQL das cópias e grava as credenciais apenas no .env. Nunca imprime segredos.
// Executado por preparar-copias.ps1. Com --testes, dá também ao utilizador de testes o necessário para os testes de cópias.
$root = dirname(__DIR__);
$private = $root.'/.tools/mysql-private.json';
$envFile = $root.'/restaurante-core/.env';
if (! is_file($private) || ! is_file($envFile)) {
    throw new RuntimeException('Falta a configuração local: execute primeiro scripts\preparar-local.ps1.');
}
$credentials = json_decode((string) file_get_contents($private), true, 512, JSON_THROW_ON_ERROR);
$env = (string) file_get_contents($envFile);
$read = function (string $key, string $text): ?string {
    return preg_match('/^'.$key.'=(.*)$/m', $text, $m) ? trim($m[1], " \t\r\"'") : null;
};
$host = $read('DB_HOST', $env) ?: '127.0.0.1';
$port = (int) ($read('DB_PORT', $env) ?: 3307);
$database = $read('DB_DATABASE', $env) ?: 'restaurante';
$rehearsal = $read('BACKUP_REHEARSAL_DATABASE', $env) ?: $database.'_ensaio';
if (! preg_match('/^[A-Za-z0-9_]+$/', $database) || ! preg_match('/^[A-Za-z0-9_]+_ensaio$/', $rehearsal) || $rehearsal === $database) {
    throw new RuntimeException('Nomes de base de dados inválidos no .env.');
}
$user = 'restaurante_copias';
$password = $read('BACKUP_DB_PASSWORD', $env) ?: bin2hex(random_bytes(32));
$pdo = new PDO("mysql:host=$host;port=$port", 'root', $credentials['root'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$escape = fn (string $name) => str_replace('_', '\_', $name);
$global = 'RELOAD, REPLICATION CLIENT, REPLICATION SLAVE, BACKUP_ADMIN, SESSION_VARIABLES_ADMIN, REPLICATION_APPLIER';
$statements = [
    "CREATE USER IF NOT EXISTS '$user'@'localhost' IDENTIFIED BY ".$pdo->quote($password),
    "ALTER USER '$user'@'localhost' IDENTIFIED BY ".$pdo->quote($password),
    "GRANT SELECT, LOCK TABLES, SHOW VIEW, TRIGGER, EVENT ON `".$escape($database)."`.* TO '$user'@'localhost'",
    "GRANT $global ON *.* TO '$user'@'localhost'",
    "GRANT ALL ON `".$escape($rehearsal)."`.* TO '$user'@'localhost'",
];
if (in_array('--testes', $argv, true)) {
    foreach ($pdo->query("SELECT host FROM mysql.user WHERE user = 'restaurante_test'")->fetchAll(PDO::FETCH_COLUMN) as $testHost) {
        $statements[] = "GRANT $global ON *.* TO 'restaurante_test'@".$pdo->quote($testHost);
        $statements[] = "GRANT ALL ON `restaurante\_test\_ensaio`.* TO 'restaurante_test'@".$pdo->quote($testHost);
    }
}
foreach ($statements as $statement) {
    $pdo->exec($statement);
}
foreach (['BACKUP_DB_USERNAME' => $user, 'BACKUP_DB_PASSWORD' => $password] as $key => $value) {
    $env = preg_match('/^'.$key.'=.*$/m', $env) ? preg_replace('/^'.$key.'=.*$/m', $key.'='.$value, $env) : rtrim($env)."\n$key=$value\n";
}
file_put_contents($envFile, $env);
$binlog = (int) $pdo->query('SELECT @@log_bin')->fetchColumn();
echo "Utilizador de cópias pronto; credenciais gravadas no .env (segredos omitidos).\n";
echo $binlog ? "Registos binários ligados: cópias incrementais disponíveis.\n" : "ATENÇÃO: registos binários desligados no MySQL; só haverá cópias completas.\n";
if (in_array('--testes', $argv, true)) {
    echo "Utilizador de testes preparado para os testes de cópias.\n";
}
