<?php
// Executado apenas pelo instalador local. Nunca imprime credenciais.
$root=dirname(__DIR__); $tools=$root.'/.tools'; $private=$tools.'/mysql-private.json';
if (file_exists($private) || file_exists($root.'/restaurante-core/.env') || file_exists($root.'/restaurante-core/.env.testing')) throw new RuntimeException('Configuração privada existente; não substituir.');
$credentials=['root'=>bin2hex(random_bytes(32)),'development'=>bin2hex(random_bytes(32)),'testing'=>bin2hex(random_bytes(32))];
file_put_contents($private,json_encode($credentials,JSON_THROW_ON_ERROR));
$sql="ALTER USER 'root'@'localhost' IDENTIFIED BY '{$credentials['root']}';\n";
foreach (['development'=>['restaurante','restaurante_dev'],'testing'=>['restaurante_test','restaurante_test']] as $type=>[$db,$username]) {
    $sql.="CREATE DATABASE $db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nCREATE USER '$username'@'localhost' IDENTIFIED BY '{$credentials[$type]}';\nGRANT ALL ON $db.* TO '$username'@'localhost';\n";
    $env=file_get_contents($root.'/restaurante-core/.env.example');
    foreach (['APP_KEY'=>'base64:'.base64_encode(random_bytes(32)),'DB_DATABASE'=>$db,'DB_USERNAME'=>$username,'DB_PASSWORD'=>$credentials[$type],'APP_ENV'=>$type==='testing'?'testing':'local'] as $key=>$value) {
        $env=preg_replace('/^'.$key.'=.*$/m',$key.'='.$value,$env);
    }
    file_put_contents($root.'/restaurante-core/'.($type==='testing'?'.env.testing':'.env'),$env);
}
file_put_contents($tools.'/mysql-init.sql',$sql);
echo "Configuração privada criada; segredos omitidos.\n";

