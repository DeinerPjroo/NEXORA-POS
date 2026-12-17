<?php

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/NexoraEvaluationDatabaseIdentity.php';

$action = $argv[1] ?? 'status';
if (PHP_SAPI !== 'cli' || ! in_array($action, ['status', 'stop'], true)) {
    throw new LogicException('Accion de laboratorio invalida.');
}
$credentials = json_decode(file_get_contents(NexoraEvaluationDatabaseIdentity::ROOT.'/admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
$pdo = new PDO('mysql:host=127.0.0.1;port=3322;dbname=mysql;charset=utf8mb4', $credentials['username'], $credentials['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$row = $pdo->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(PDO::FETCH_ASSOC);
NexoraEvaluationDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3322], $row, true);
if ($action === 'stop') {
    $pdo->exec('SHUTDOWN');
    echo "Apagado ordenado solicitado SOLO al laboratorio3322.\n";
} else {
    echo json_encode($row, JSON_UNESCAPED_SLASHES).PHP_EOL;
}
