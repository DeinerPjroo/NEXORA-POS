<?php

require __DIR__.'/lib/NexoraDatabaseIdentity.php';
$config = ['host' => '127.0.0.1', 'port' => 3318];
$row = ['port' => 3318, 'datadir' => NexoraDatabaseIdentity::DATA, 'database_name' => 'nexora_pos', 'recovery' => 0];
NexoraDatabaseIdentity::verify($config, $row);
$count = 1;
$reject = function ($config, $row, $testing = false) use (&$count) {
    try {
        NexoraDatabaseIdentity::verify($config, $row, $testing);
    } catch (LogicException) {
        $count++;

        return;
    }
    throw new RuntimeException('Se acepto una identidad insegura.');
};
foreach ([3308, 3306, 3319] as $port) {
    $reject(array_replace($config, ['port' => $port]), $row);
}
$reject($config, array_replace($row, ['datadir' => 'C:/xampp/mysql/data']));
$reject($config, array_replace($row, ['datadir' => 'C:/xampp/htdocs/NEXORA POS/.runtime/recovery3319/clean-data']));
$reject($config, array_replace($row, ['datadir' => 'C:/Users/USUARIO/Nexora-Recovery-20261209/clean-data']));
$reject($config, array_replace($row, ['port' => 3308]));
$reject($config, array_replace($row, ['recovery' => 1]));
$reject($config, array_replace($row, ['database_name' => 'otro_proyecto']));
$reject($config, $row, true);
$reject(array_replace($config, ['url' => 'mysql://localhost']), $row);
$reject(array_replace($config, ['write' => ['host' => 'localhost']]), $row);
$reject($config, array_replace($row, ['database_name' => 'nexora_test_0123456789abcdef']), true);
require_once __DIR__.'/lib/NexoraTestDatabaseIdentity.php';
$testConfig = ['host' => '127.0.0.1', 'port' => NexoraTestDatabaseIdentity::PORT];
$testRow = ['port' => NexoraTestDatabaseIdentity::PORT, 'datadir' => NexoraTestDatabaseIdentity::DATA, 'recovery' => 0, 'database_name' => 'nexora_test_0123456789abcdef'];
NexoraDatabaseIdentity::verify($testConfig, $testRow, true);
$count++;
foreach ([3306, 3308, 3318, 3319, 3320] as $port) {
    $reject(array_replace($testConfig, ['port' => $port]), $testRow, true);
}
$reject($testConfig, array_replace($testRow, ['datadir' => NexoraDatabaseIdentity::DATA]), true);
$reject($testConfig, array_replace($testRow, ['datadir' => 'C:/xampp/htdocs/NEXORA POS/.runtime/sql-test3320/data']), true);
$reject($testConfig, array_replace($testRow, ['datadir' => 'C:/xampp/htdocs/NEXORA POS/.runtime/sql-test3320-recovery-20261216-9f3fb7b0/data']), true);
$reject($testConfig, array_replace($testRow, ['datadir' => 'C:/xampp/htdocs/NEXORA POS/.runtime/sql-test3320-isolated-20261216/data']), true);
$reject($testConfig, array_replace($testRow, ['datadir' => 'C:/xampp/htdocs/NEXORA POS/.runtime/sql-test3320-diagnostic-20261216/data']), true);
$reject($testConfig, array_replace($testRow, ['database_name' => 'nexora_pos']), true);
$reject($testConfig, array_replace($testRow, ['recovery' => 1]), true);
$reject($testConfig, $testRow);
$reject(array_replace($testConfig, ['url' => 'mysql://localhost']), $testRow, true);
echo $count." verificaciones de identidad aprobadas, sin conexion ni escrituras SQL.\n";
