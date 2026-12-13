<?php

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/NexoraTestDatabaseIdentity.php';
$root = dirname(__DIR__).'/.runtime/sql-test3320';
$secret = json_decode(file_get_contents($root.'/admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
$config = ['host' => '127.0.0.1', 'port' => 3320];
NexoraTestDatabaseIdentity::configuration($config);
$db = new PDO('mysql:host=127.0.0.1;port=3320;dbname=mysql', $secret['username'], $secret['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$id = $db->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name')->fetch(PDO::FETCH_ASSOC);
NexoraTestDatabaseIdentity::verify($config, $id, true);
if (($argv[1] ?? 'status') === 'stop') {
    $db->exec('SHUTDOWN');
    echo "Apagado ordenado solo del motor de pruebas3320.\n";
} else {
    echo json_encode($id, JSON_UNESCAPED_SLASHES).PHP_EOL;
}
