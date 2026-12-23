<?php

// Narrow defensive change to the explicitly authorized private main3323; only two default PUBLIC scopes.
require __DIR__.'/../scripts/lib/NexoraDatabaseIdentity.php';
if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['--check', '--apply'], true)) {
    throw new LogicException('Use --check or --apply from CLI');
}
$root = dirname(__DIR__).'/.runtime';
$credentials = json_decode(file_get_contents($root.'/database-credentials.private.json'), true, 512, JSON_THROW_ON_ERROR);
$pdo = new PDO('mysql:host=127.0.0.1;port=3323;dbname=nexora_pos', $credentials['admin']['username'], $credentials['admin']['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$identity = $pdo->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(PDO::FETCH_ASSOC);
NexoraDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3323], $identity);
if ((int) $pdo->query("SELECT GET_LOCK('NexoraAuthorizedPublicScopes3323',0)")->fetchColumn() !== 1) {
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
        echo json_encode(['port' => 3323, 'default_public_test_scopes' => count($rows)]).PHP_EOL;
        exit(0);
    }
    if (count($rows) !== 2 || (int) $pdo->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB='test' OR LEFT(DB,5)='test_'")->fetchColumn() !== 0) {
        throw new LogicException('Ambiguous grants or active default test databases; no mutation');
    }
    $others = fn () => hash('sha256', serialize($pdo->query("SELECT * FROM mysql.db WHERE User<>'PUBLIC' ORDER BY Host,Db,User")->fetchAll(PDO::FETCH_ASSOC)));
    $before = $others();
    $business = fn () => $pdo->query('SELECT (SELECT COUNT(*) FROM sales) sales,(SELECT COUNT(*) FROM payments) payments,(SELECT COUNT(*) FROM migrations) migrations')->fetch(PDO::FETCH_ASSOC);
    $originalBusiness = $business();
    if ((int) $pdo->query("SELECT COUNT(*) FROM mysql.tables_priv WHERE User='PUBLIC'")->fetchColumn() !== 0 || (int) $pdo->query("SELECT COUNT(*) FROM mysql.procs_priv WHERE User='PUBLIC'")->fetchColumn() !== 0) {
        throw new LogicException('Unexpected PUBLIC object grants');
    }
    foreach ($pdo->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA')->fetchAll(PDO::FETCH_COLUMN) as $schema) {
        if ($schema !== 'test' && ! str_starts_with($schema, 'test_')) {
            continue;
        }
        $q = $pdo->quote($schema);
        foreach (['TABLES' => 'TABLE_SCHEMA', 'ROUTINES' => 'ROUTINE_SCHEMA', 'EVENTS' => 'EVENT_SCHEMA'] as $table => $column) {
            if ((int) $pdo->query('SELECT COUNT(*) FROM information_schema.'.$table.' WHERE '.$column.'='.$q)->fetchColumn() !== 0) {
                throw new LogicException('Nonempty default test scope; stop for dependency review');
            }
        }
    }
    $app = new PDO('mysql:host=127.0.0.1;port=3323;dbname=nexora_pos', $credentials['app']['username'], $credentials['app']['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $appBefore = $app->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
    $explicit = fn ($grants) => array_values(array_filter($grants, fn ($g) => ! str_ends_with($g, ' TO PUBLIC')));
    $globalBefore = hash('sha256', serialize($pdo->query("SELECT * FROM mysql.global_priv WHERE User<>'PUBLIC' ORDER BY Host,User")->fetchAll(PDO::FETCH_ASSOC)));
    $directory = dirname(__DIR__).'/.runtime/main3323-public-security';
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
    if ($business() !== $originalBusiness || $explicit($appBefore) !== $explicit($app->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN)) || ! hash_equals($globalBefore, hash('sha256', serialize($pdo->query("SELECT * FROM mysql.global_priv WHERE User<>'PUBLIC' ORDER BY Host,User")->fetchAll(PDO::FETCH_ASSOC)))) || ! hash_equals($before, $others()) || (int) $pdo->query("SELECT COUNT(*) FROM mysql.db WHERE User='PUBLIC'")->fetchColumn() !== 0) {
        throw new LogicException('Postcondition failed; preserve evidence and stop');
    }
    file_put_contents($file.'.result.json', json_encode(['port' => 3323, 'scopes_removed' => 2, 'non_public_db_grants_unchanged' => true, 'business_data_mutated' => false, 'business_counts_unchanged' => $originalBusiness, 'non_public_global_grants_unchanged' => true, 'app_explicit_grants_unchanged' => true]));
    echo "Removed only default PUBLIC test/test-prefix grants on3323; backup verified, other DB grants unchanged\n";
} finally {
    $pdo->query("SELECT RELEASE_LOCK('NexoraAuthorizedPublicScopes3323')");
}
