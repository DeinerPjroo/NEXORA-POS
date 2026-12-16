<?php

require __DIR__.'/lib/NexoraTestDatabaseIdentity.php';
if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? 'create', ['create', 'verify'], true) || disk_free_space(__DIR__.'/..') < 1024 ** 3) {
    throw new LogicException('CLI, safe action and free space required');
}
$root = NexoraTestDatabaseIdentity::ROOT;
$c = json_decode(file_get_contents($root.'/admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
$p = new PDO('mysql:host=127.0.0.1;port='.NexoraTestDatabaseIdentity::PORT.';dbname=mysql', $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
$id = $p->query('SELECT @@port port,@@datadir datadir,@@version version,@@innodb_force_recovery recovery,DATABASE() database_name')->fetch(PDO::FETCH_ASSOC);
NexoraTestDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => NexoraTestDatabaseIdentity::PORT], $id, true);
if (! str_starts_with($id['version'], '10.4.34-MariaDB')) {
    throw new RuntimeException('Unexpected test version');
}
$pointer = $root.'/compatibility.private.json';
if (($argv[1] ?? '') === 'verify') {
    $m = json_decode(file_get_contents($pointer), true);
    $db = $m['database'];
    if (! preg_match('/^nexora_test_[a-f0-9]{16}$/D', $db)) {
        throw new RuntimeException('Bad db');
    }
    $p->exec('USE `'.$db.'`');
    $ok = $p->query('SELECT amount FROM child WHERE id=1')->fetchColumn() === '123456789.0101' && (int) $p->query('SELECT COUNT(*) FROM child')->fetchColumn() === 1;
    if (! $ok) {
        throw new RuntimeException('Persistence mismatch');
    }
    echo json_encode(['identity' => $id, 'persisted' => true]);
    exit;
}
$db = 'nexora_test_'.bin2hex(random_bytes(8));
$p->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$p->exec('USE `'.$db.'`');
$p->exec('CREATE TABLE parent(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
$p->exec('CREATE TABLE child(id BIGINT UNSIGNED PRIMARY KEY,parent_id BIGINT UNSIGNED NOT NULL,amount DECIMAL(19,4) NOT NULL, metadata JSON NOT NULL,FOREIGN KEY(parent_id) REFERENCES parent(id)) ENGINE=InnoDB');
$p->exec('INSERT INTO parent VALUES(1)');
$q = $p->prepare('INSERT INTO child VALUES(?,?,?,?)');
$q->execute([1, 1, '123456789.0101', json_encode(['method' => ['name' => 'Prueba', 'enabled' => true]])]);
$authentication = false;
try {
    new PDO('mysql:host=127.0.0.1;port='.NexoraTestDatabaseIdentity::PORT.';dbname=mysql', $c['username'], bin2hex(random_bytes(32)), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    $authentication = (int) ($e->errorInfo[1] ?? 0) === 1045;
}
$checks = ['invalid_password_rejected' => $authentication, 'decimal' => $p->query('SELECT amount FROM child')->fetchColumn() === '123456789.0101', 'json' => $p->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.method.name')) FROM child")->fetchColumn() === 'Prueba'];
$p->beginTransaction();
$q->execute([2, 1, '0.0100', '{}']);
$p->rollBack();
$checks['rollback'] = (int) $p->query('SELECT COUNT(*) FROM child')->fetchColumn() === 1;
try {
    $q->execute([3, 999, '1', '{}']);
    $checks['fk'] = false;
} catch (PDOException $e) {
    $checks['fk'] = $e->getCode() === '23000';
}
$p->beginTransaction();
$p->exec('UPDATE child SET amount=123456789.0101 WHERE id=1');
$p->commit();
$checks['commit'] = $p->query('SELECT amount FROM child')->fetchColumn() === '123456789.0101';
if (in_array(false, $checks, true)) {
    throw new RuntimeException('Compatibility failed');
}
file_put_contents($pointer, json_encode(['database' => $db, 'identity' => $id, 'checks' => $checks], JSON_PRETTY_PRINT));
echo json_encode(['database' => $db, 'identity' => $id, 'checks' => $checks]);
