<?php

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/NexoraTestDatabaseIdentity.php';
require __DIR__.'/lib/NexoraStorageBudget.php';
use Symfony\Component\Process\Process;

$root = NexoraTestDatabaseIdentity::ROOT;
if (is_file($root.'/admin.private.json') && is_file($root.'/my.ini')) {
    echo "Entorno de pruebas ya preparado; no se modifico.\n";
    exit;
}
if (file_exists($root)) {
    throw new RuntimeException('Directorio existente incompleto; conservar para diagnostico.');
}
NexoraStorageBudget::require(dirname(__DIR__), 'private-test-engine-initialization', 1024 ** 3);
$probe = new Process(['powershell', '-NoProfile', '-Command', 'if(Get-NetTCPConnection -LocalPort 3321 -State Listen -ErrorAction SilentlyContinue){exit 1}']);
$probe->run();
if (! $probe->isSuccessful()) {
    throw new RuntimeException('Puerto3321 ocupado.');
}
mkdir($root, 0700, true);
$password = bin2hex(random_bytes(24));
file_put_contents($root.'/admin.private.json', json_encode(['username' => 'root', 'password' => $password]));
$init = new Process([NexoraTestDatabaseIdentity::BIN.'/mysql_install_db.exe', '--datadir='.$root.'/data', '--port=3321', '--password='.$password], $root);
$init->setTimeout(120);
$init->run();
file_put_contents($root.'/initialize.private.log', $init->getOutput().$init->getErrorOutput());
if (! $init->isSuccessful()) {
    throw new RuntimeException('No se inicializo motor privado de pruebas.');
}
$data = str_replace('\\', '/', realpath($root.'/data'));
if (strcasecmp($data, NexoraTestDatabaseIdentity::DATA) !== 0) {
    throw new RuntimeException('Ruta inesperada.');
}
$base = NexoraTestDatabaseIdentity::DISTRIBUTION;
$r = str_replace('\\', '/', realpath($root));
file_put_contents($root.'/my.ini', "[mysqld]\nbasedir=$base\ndatadir=$data\nport=3321\nbind-address=127.0.0.1\nevent-scheduler=OFF\nskip-slave-start\nskip-log-bin\npid-file=$r/server.pid\nlog-error=$r/server.log\n");
echo "Preparado motor3321 separado; principal3318 y XAMPP intactos.\n";
