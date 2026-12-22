<?php

// Narrow defensive change to the existing private 3322 laboratory only.
require __DIR__.'/../scripts/lib/NexoraEvaluationDatabaseIdentity.php';
if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['--check', '--apply'], true)) {
    throw new LogicException('Use --check or --apply from CLI');
}
$root = NexoraEvaluationDatabaseIdentity::ROOT;
$credentials = json_decode(file_get_contents($root.'/admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
$pdo = new PDO('mysql:host=127.0.0.1;port=3322;dbname=mysql', $credentials['username'], $credentials['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$identity = $pdo->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(PDO::FETCH_ASSOC);
NexoraEvaluationDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3322], $identity, true);
if ((int) $pdo->query("SELECT GET_LOCK('NexoraB1PublicTestScopes3322',0)")->fetchColumn() !== 1) {
    throw new LogicException('Security change already running');
}
try {
    $rows = $pdo->query("SELECT Host,User,Db FROM mysql.db WHERE User='PUBLIC' ORDER BY Db")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        if ($row['Host'] !== '' || ! in_array($row['Db'], ['test', 'test\\_%'], true)) {
            throw new LogicException('Unexpected PUBLIC grant; manual review required');
        }
    }
    if (($argv[1] ?? '') === '--check' || ! $rows) {
        echo json_encode(['port' => 3322, 'default_public_test_scopes' => count($rows)]).PHP_EOL;
        exit(0);
    }
    if (count($rows) !== 2 || (int) $pdo->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB='test' OR DB LIKE 'test\\\\_%'")->fetchColumn() !== 0) {
        throw new LogicException('Ambiguous grants or active default test databases; no mutation');
    }
    $others = fn () => hash('sha256', serialize($pdo->query("SELECT * FROM mysql.db WHERE User<>'PUBLIC' ORDER BY Host,Db,User")->fetchAll(PDO::FETCH_ASSOC)));
    $before = $others();
    $directory = dirname(__DIR__).'/.runtime/local-b1-sql-security';
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    $file = $directory.'/public-before-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.private.sql';
    file_put_contents($file, implode(";\n", $pdo->query('SHOW GRANTS FOR PUBLIC')->fetchAll(PDO::FETCH_COLUMN)).";\n");
    file_put_contents($file.'.sha256', hash_file('sha256', $file));
    if (! hash_equals(file_get_contents($file.'.sha256'), hash_file('sha256', $file))) {
        throw new LogicException('Grant backup verification failed');
    }
    $pdo->exec('REVOKE ALL PRIVILEGES ON `test`.* FROM PUBLIC');
    $pdo->exec('REVOKE ALL PRIVILEGES ON `test\\_%`.* FROM PUBLIC');
    if (! hash_equals($before, $others()) || (int) $pdo->query("SELECT COUNT(*) FROM mysql.db WHERE User='PUBLIC'")->fetchColumn() !== 0) {
        throw new LogicException('Postcondition failed; preserve evidence and stop');
    }
    file_put_contents($file.'.result.json', json_encode(['port' => 3322, 'scopes_removed' => 2, 'non_public_db_grants_unchanged' => true, 'business_data_mutated' => false]));
    echo "Removed only default PUBLIC test/test-prefix grants on3322; backup verified, other DB grants unchanged\n";
} finally {
    $pdo->query("SELECT RELEASE_LOCK('NexoraB1PublicTestScopes3322')");
}
