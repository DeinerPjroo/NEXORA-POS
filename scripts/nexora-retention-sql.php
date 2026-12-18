<?php

use Symfony\Component\Process\Process;

// CLI-only retention. Closed server profiles; no prefix-only cleanup and no physical datadir deletion.
require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/NexoraEvaluationDatabaseIdentity.php';
require __DIR__.'/lib/NexoraTestDatabaseIdentity.php';
require __DIR__.'/lib/NexoraRetentionEvidence.php';
function retentionSources(): string
{
    return NexoraRetentionEvidence::sources();
}
$options = getopt('', ['apply', 'historical', 'run:', 'port:', 'expired-failure', 'sweep']);
$apply = isset($options['apply']);
$expiredFailure = isset($options['expired-failure']);
$port = (int) ($options['port'] ?? 3322);
if (PHP_SAPI !== 'cli' || ! in_array($port, [3321, 3322], true)) {
    throw new LogicException('Only private CLI test profiles3321/3322');
}
$root = $port === 3322 ? NexoraEvaluationDatabaseIdentity::ROOT : NexoraTestDatabaseIdentity::ROOT;
if (isset($options['sweep'])) {
    if (isset($options['run']) || isset($options['historical'])) {
        throw new LogicException('Separate explicit sweep scope');
    }
    $eligible = 0;
    $examined = 0;
    foreach (glob($root.'/runs/*.private.json') as $runFile) {
        $run = json_decode(file_get_contents($runFile), true, 512, JSON_THROW_ON_ERROR);
        if (($run['retention']['purpose'] ?? '') !== 'regenerable_test_fixture' || empty($run['retention']['lease_closed']) || isset($run['retention']['deleted_at'])) {
            continue;
        }
        $failure = ($run['exit_code'] ?? 0) > 0;
        if (! NexoraRetentionEvidence::eligible($run, $failure, time())) {
            continue;
        }
        if ($examined++ >= 3) {
            break;
        }
        $args = [PHP_BINARY, __FILE__, '--run='.$run['database'], '--port='.$port];
        if ($failure) {
            $args[] = '--expired-failure';
        }
        if ($apply) {
            $args[] = '--apply';
        }
        $check = new Process($args);
        $check->setTimeout(30)->run();
        if ($check->isSuccessful()) {
            $eligible++;
        } else {
            fwrite(STDERR, "Registered fixture retained: verification incomplete.\n");
        }
    }
    echo json_encode(['mode' => $apply ? 'apply' : 'dry-run', 'verified_registered_runs' => $eligible]).PHP_EOL;
    exit;
}

$state = __DIR__.'/../.runtime/'.(isset($options['historical']) ? 'cleanup-20261218' : 'retention-sql');
if (! is_dir($state)) {
    mkdir($state, 0700, true);
}
if (isset($options['historical'])) {
    if ($port !== 3322 || isset($options['run']) || $expiredFailure) {
        throw new LogicException('Historical scope fixed3322');
    }
    if (! hash_equals('49ada250379e7e2af6b2d3386c25186b265d931ef3cb420c72eff61b5cbbc775', hash_file('sha256', $state.'/sql-plan.private.json'))) {
        throw new LogicException('Historical allowlist changed');
    }
    $plan = json_decode(file_get_contents($state.'/sql-plan.private.json'), true, 512, JSON_THROW_ON_ERROR);
    if (($plan['authorization'] ?? '') !== '152af20f-3c61-462d-bb2b-123aaef5d239') {
        throw new LogicException('Missing explicit authorization');
    }$entries = $plan['entries'];
} else {
    $name = $options['run'] ?? '';
    if (! preg_match('/\Anexora_test_[a-f0-9]{16}\z/', $name)) {
        throw new LogicException('Explicit run required');
    }
    $file = $root.'/runs/'.$name.'.private.json';
    $m = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    if (($m['retention']['purpose'] ?? '') !== 'regenerable_test_fixture' || ($m['retention']['lease_closed'] ?? false) !== true || ($m['retention']['protected'] ?? true) !== false || ! empty($m['retention']['investigation_active']) || ($m['retention']['source_digest'] ?? '') !== retentionSources()) {
        throw new LogicException('Unregistered/protected/active/changed-source run');
    }
    if (($m['retention']['owner'] ?? '') !== ($port === 3322 ? 'scripts/evaluate-sql.php' : 'scripts/test-mysql.php')) {
        throw new LogicException('Owner mismatch');
    }
    $log = $file.'.result.log';
    if (! is_file($log) || ! hash_equals($m['retention']['result_sha256'] ?? '', hash_file('sha256', $log))) {
        throw new LogicException('Results not retained');
    }
    $entries = [['database' => $name, 'manifest_sha256' => hash_file('sha256', $file), 'source_digest' => retentionSources()]];
}
$secret = json_decode(file_get_contents($root.'/admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
$p = new PDO("mysql:host=127.0.0.1;port=$port;dbname=mysql;charset=utf8mb4", $secret['username'], $secret['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$identity = function () use ($p, $port) {
    $id = $p->query('SELECT @@port port,@@datadir datadir,@@version version,@@innodb_force_recovery recovery,DATABASE() database_name')->fetch(PDO::FETCH_ASSOC);
    if ($port === 3322) {
        NexoraEvaluationDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3322], $id, true);
    } else {
        NexoraTestDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3321], $id, true);
    }

    return $id;
};
$identity();
if ($p->query("SELECT GET_LOCK('nexora_test_retention',0)")->fetchColumn() != 1) {
    throw new LogicException('Retention lock busy');
}
try {
    foreach ($entries as $entry) {
        $name = $entry['database'];
        if (! preg_match('/\Anexora_test_[a-f0-9]{16}\z/', $name)) {
            throw new LogicException('Exact test name required');
        }
        $file = $root.'/runs/'.$name.'.private.json';
        $m = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $eligibleResult = NexoraRetentionEvidence::eligible($m, $expiredFailure, time());
        if (! hash_equals($entry['manifest_sha256'], hash_file('sha256', $file)) || ($entry['source_digest'] ?? '') !== retentionSources() || ($m['database'] ?? '') !== $name || ($m['phase'] ?? '') !== 'ready' || ! $eligibleResult || ($m['account_revoked'] ?? false) !== true || ! empty($m['identity_sandbox']) || empty($m['filter'])) {
            throw new LogicException('Run is not a completed reproducible successful fixture');
        }
        $filter = $m['filter'];
        $tests = '';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../backend/tests', FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && $f->getExtension() === 'php') {
                $tests .= file_get_contents($f->getPathname());
            }
        }
        foreach (($filter === '@all' && ! isset($options['historical']) ? [] : explode('|', $filter)) as $token) {
            $token = rtrim($token, ':');
            foreach (explode('::', $token) as $part) {
                if ($part && strpos($tests, $part) === false) {
                    throw new LogicException('Test source not found');
                }
            }
        }
        $q = $p->quote($name);
        $receiptFile = $state.'/sql-cleanup.private.jsonl';
        $previous = false;
        if (is_file($receiptFile)) {
            foreach (file($receiptFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $receipt = json_decode($line, true);
                if (($receipt['action'] ?? '') === 'schema_deleted' && ($receipt['database'] ?? '') === $name && (int) ($receipt['port'] ?? 0) === $port) {
                    $previous = true;
                }
            }
        }
        $exists = (bool) $p->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=$q")->fetchColumn();
        if ($exists && ($previous || isset($m['retention']['deleted_at']))) {
            throw new LogicException('Schema recreated after deletion: preserve, no old authorization reuse');
        }
        if ($exists && ! isset($options['historical']) && (! is_string($m['retention']['data_sha256'] ?? null) || ! hash_equals($m['retention']['data_sha256'], NexoraRetentionEvidence::snapshot($p, $name)))) {
            throw new LogicException('Fixture changed after closure: preserve');
        }

        if (! $p->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=$q")->fetchColumn()) {
            echo "$name already absent; no DDL\n";

            continue;
        }
        if ($p->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=$q AND TABLE_NAME LIKE 'identity\\_%'")->fetchColumn()) {
            throw new LogicException('Identity maps protected');
        }
        if ($p->query("SELECT COUNT(*) FROM `$name`.tenants WHERE LOWER(name) LIKE '%louis%'")->fetchColumn()) {
            throw new LogicException('Louis data protected');
        }
        if ($p->query("SELECT COUNT(*) FROM `$name`.audit_logs WHERE action LIKE 'simulation.%'")->fetchColumn()) {
            throw new LogicException('Simulation/recovery protected');
        }
        if ($p->query("SELECT COUNT(*) FROM `$name`.sales")->fetchColumn() > 1000 || $p->query("SELECT COUNT(*) FROM `$name`.users")->fetchColumn() > 200) {
            throw new LogicException('Unexpected fixture volume');
        }
        if ($p->query("SELECT COUNT(*) FROM mysql.db WHERE Db=$q")->fetchColumn()) {
            throw new LogicException('Scoped credentials still exist');
        }
        $migrations = (int) $p->query("SELECT COUNT(*) FROM `$name`.migrations")->fetchColumn();
        if ($migrations !== ($m['migrations'] ?? -1)) {
            throw new LogicException('Migration mismatch');
        }
        $idle = function () use ($p, $q) {
            if ($p->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND (DB=$q OR INFO LIKE CONCAT('%', $q, '%'))")->fetchColumn()) {
                throw new LogicException('Schema in use');
            }
        };
        $idle();
        $summary = ['database' => $name, 'port' => $port, 'table_count' => $p->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=$q")->fetchColumn(), 'filter' => $filter, 'manifest_sha256' => $entry['manifest_sha256'], 'at' => gmdate(DATE_ATOM)];
        echo ($apply ? 'APPLY ' : 'DRY-RUN ').$name.' verified synthetic fixture'.PHP_EOL;
        if ($apply) {
            $identity();
            $idle();
            file_put_contents($state.'/sql-cleanup.private.jsonl', json_encode(['action' => 'drop_intent', ...$summary])."\n", FILE_APPEND | LOCK_EX);
            $p->exec('DROP DATABASE `'.$name.'`');
            if ($p->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=$q")->fetchColumn()) {
                throw new RuntimeException('Schema still exists');
            }file_put_contents($state.'/sql-cleanup.private.jsonl', json_encode(['action' => 'schema_deleted', ...$summary])."\n", FILE_APPEND | LOCK_EX);
            if (! isset($options['historical'])) {
                $m['retention']['deleted_at'] = gmdate(DATE_ATOM);
                file_put_contents($file, json_encode($m, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            }
        }
    }
} finally {
    $p->query("SELECT RELEASE_LOCK('nexora_test_retention')");
}
