<?php

// Read-only review. No grant/DDL/DML statement is accepted or executed.
require __DIR__.'/../scripts/lib/NexoraDatabaseIdentity.php';
$root = dirname(__DIR__).'/.runtime';
$secrets = json_decode(file_get_contents($root.'/database-credentials.private.json'), true, 512, JSON_THROW_ON_ERROR);
$pdo = new PDO('mysql:host=127.0.0.1;port=3323;dbname=nexora_pos', $secrets['admin']['username'], $secrets['admin']['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$id = $pdo->query('SELECT @@port port,@@datadir datadir,@@version version,@@innodb_force_recovery recovery,DATABASE() database_name,@@bind_address bind_address')->fetch(PDO::FETCH_ASSOC);
NexoraDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3323], $id);
$rows = $pdo->query("SELECT Host,User,Db FROM mysql.db WHERE User='PUBLIC' ORDER BY Db")->fetchAll(PDO::FETCH_ASSOC);
$accounts = $pdo->query("SELECT User,Host FROM mysql.global_priv WHERE User<>'PUBLIC' ORDER BY User,Host")->fetchAll(PDO::FETCH_ASSOC);
$testSchemas = [];
foreach ($pdo->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA')->fetchAll(PDO::FETCH_COLUMN) as $db) {
    if ($db === 'test' || str_starts_with($db, 'test_')) {
        $q = $pdo->quote($db);
        $testSchemas[$db] = ['tables' => (int) $pdo->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='.$q)->fetchColumn(), 'routines' => (int) $pdo->query('SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='.$q)->fetchColumn()];
    }
}
$app = new PDO('mysql:host=127.0.0.1;port=3323;dbname=nexora_pos', $secrets['app']['username'], $secrets['app']['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$effective = [];
foreach ($app->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
    $effective[] = strstr($grant, ' TO ', true);
}
$active = $pdo->query("SELECT DB,COMMAND,COUNT(*) count FROM information_schema.PROCESSLIST WHERE DB='test' OR LEFT(DB,5)='test_' GROUP BY DB,COMMAND")->fetchAll(PDO::FETCH_ASSOC);
$counts = $pdo->query('SELECT (SELECT COUNT(*) FROM sales) sales,(SELECT COUNT(*) FROM payments) payments')->fetch(PDO::FETCH_ASSOC);
$out = ['at' => gmdate(DATE_ATOM), 'identity' => $id, 'public_db_scopes' => $rows, 'sql_accounts_inheriting_public' => $accounts, 'app_effective_grants' => $effective, 'default_test_schema_objects' => $testSchemas, 'active_default_test_connections' => $active, 'business_counts' => $counts, 'mutations' => 0, 'employee_accounts_are_not_sql_accounts' => true];
$file = $root.'/local-b2-main-grants-review.private.json';
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
file_put_contents($file.'.sha256', hash_file('sha256', $file));
echo json_encode(['port' => 3323, 'read_only' => true, 'public_scopes' => count($rows), 'affected_sql_accounts' => count($accounts), 'default_test_schemas' => $testSchemas, 'active_test_connections' => count($active), 'sales' => $counts['sales'], 'payments' => $counts['payments']]).PHP_EOL;
