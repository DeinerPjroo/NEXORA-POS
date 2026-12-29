<?php

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\MigrationEnded;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Process\Process;

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/NexoraEvaluationDatabaseIdentity.php';
require __DIR__.'/lib/NexoraStorageBudget.php';
require __DIR__.'/lib/NexoraRetentionEvidence.php';
if (getenv('NEXORA_B4_INTEGRATED') === '6-B4' || getenv('NEXORA_B4_DIAGNOSTIC') === 'cloud-login') {
    require_once __DIR__.'/lib/B4Supervision.php';
    B4Supervision::assertRunning('sql-evaluator');
    if (! getenv('NEXORA_B4_DIAGNOSTIC')) {
        B4Supervision::assertStorage();
    }
}
if (PHP_SAPI !== 'cli') {
    throw new LogicException('Solo consola.');
}

if (($argv[1] ?? '') === '--migrate-stage') {
    if (! NexoraEvaluationDatabaseIdentity::enabled() || getenv('NEXORA_EVAL_STAGE') !== 'migrate') {
        throw new LogicException('Etapa privada no autorizada.');
    }
    $app = require __DIR__.'/../backend/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
    Event::listen(CommandStarting::class, function ($event) {
        if (! in_array($event->command, ['migrate', 'migrate:install'], true)) {
            throw new LogicException('Solo migrate normal e instalacion de su tabla en esquema recien creado.');
        }
    });
    $ddl = null;
    if (getenv('NEXORA_B4_ATTEMPT') === '10') {
        require_once __DIR__.'/lib/B4DdlClient.php';
        $ddl = B4DdlClient::connect((string) getenv('NEXORA_B4_DDL_CHANNEL'), DB::connection()->getPdo());
        Event::listen(MigrationStarted::class, static function ($event) use ($ddl) {
            if ($event->method !== 'up') {
                throw new LogicException('Only new fixture migrations');
            }
            $ddl->before('migration:'.$event->name);
        });
        Event::listen(MigrationEnded::class, static fn ($event) => $ddl->after('migration:'.$event->name));
        Event::listen(CommandStarting::class, static function ($event) use ($ddl) {
            if ($event->command === 'migrate:install') {
                $ddl->before('repository:install');
            }
        });
        Event::listen(CommandFinished::class, static function ($event) use ($ddl) {
            if ($event->command === 'migrate:install' && $event->exitCode === 0) {
                $ddl->after('repository:install');
            }
        });
    }
    $code = Artisan::call('migrate', ['--force' => true]);
    echo Artisan::output();
    if ($code === 0 && getenv('NEXORA_IDENTITY_SANDBOX') === '6-A3') {
        $code = Artisan::call('migrate', ['--force' => true, '--path' => 'database/sandbox/phase6']);
        echo Artisan::output();
    }
    if ($code === 0 && getenv('NEXORA_LAN_SANDBOX') === '6-B2') {
        $code = Artisan::call('migrate', ['--force' => true, '--path' => 'database/sandbox/network']);
        echo Artisan::output();
    }
    if ($code === 0 && getenv('NEXORA_IDENTITY_LOCAL_SANDBOX') === '6-B3') {
        $code = Artisan::call('migrate', ['--force' => true, '--path' => 'database/sandbox/identity']);
        echo Artisan::output();
    }
    if ($code === 0 && getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') === '6-B4') {
        $code = Artisan::call('migrate', ['--force' => true, '--path' => 'database/sandbox/commercial']);
        echo Artisan::output();
    }
    if ($ddl !== null && $code === 0) {
        $ddl->finish();
    }
    exit($code);
}

if (getenv('NEXORA_B4_ATTEMPT') === '10') {
    require_once __DIR__.'/lib/B4Attempt10Fixtures.php';
    exit(B4Attempt10Fixtures::execute($argv));
}

$option = $argv[1] ?? '';
if (! preg_match('/\A--filter=([A-Za-z0-9_:|.]{1,500})\z/', $option, $matches) || (count($argv) !== 2 && ! (count($argv) === 3 && in_array($argv[2], ['--identity-sandbox', '--local-network', '--local-identity', '--local-commercial', '--local-financial'], true)))) {
    throw new LogicException('Usa --filter=casos dirigidos.');
}
$filter = $matches[1];
$identitySandbox = ($argv[2] ?? '') === '--identity-sandbox';
$localFinancial = ($argv[2] ?? '') === '--local-financial';
$localCommercial = ($argv[2] ?? '') === '--local-commercial' || $localFinancial;
if ($localFinancial && ! in_array($filter, ['LocalCommercialRuntimeTest', 'OfflineOperationalIntegrationTest', 'OfflineOperationalConcurrencyTest::test_concurrent_expired_payments_preserve_balance_and_idempotency'], true)) {
    throw new LogicException('Only registered6-B4-D financial cases.');
}
$localIdentity = ($argv[2] ?? '') === '--local-identity' || $localCommercial;
$localNetwork = ($argv[2] ?? '') === '--local-network' || $localIdentity;
if ($localCommercial && ! in_array($filter, ['OfflineOperationalIntegrationTest', 'OfflineOperationalConcurrencyTest::test_concurrent_expired_payments_preserve_balance_and_idempotency', 'OfflineCommercialLicenseTest', 'OfflineCommercialLicenseConcurrencyTest::test_replayed_signed_revision_is_applied_once', 'CloudOfflinePanelTest::test_local_read_route_requires_login_and_cannot_enable_runtime', 'CloudOfflinePanelTest', 'CloudOfflineAdministrationTest', 'CloudOfflineRecipientTest', 'CloudOfflineEnrollmentTest', 'CloudOfflineEnrollmentTest::test_signed_revocation_receipt_must_confirm_exact_delivery_operation', 'CloudCommercialExchangeTest', 'LocalCommercialRuntimeTest', 'CloudOfflineBudgetConcurrencyTest::test_parallel_assignments_do_not_overallocate'], true)) {
    throw new LogicException('Only registered6-B4 case');
}
if ($localCommercial && ! extension_loaded('sodium')) {
    throw new LogicException('Use PHP -d extension=sodium for the6-B4 evaluator.');
}
if ($localIdentity && ! $localCommercial && ! preg_match('/\ALocalIdentity(?:EnrollmentTest(?:::test_[a-z_]+)?|RuntimeTest|ProvisioningTest(?:::test_[a-z_]+)?|Test(?:::test_[a-z_]+)?|ConcurrencyTest(?:::test_[a-z_]+)?)\z/', $filter)) {
    throw new LogicException('Only registered6-B3 case');
}
if ($localNetwork && ! $localIdentity && ! in_array($filter, ['LocalServerNetworkTest', 'LocalNetworkPolicyTest'], true)) {
    throw new LogicException('Only registered6-B2 case');
}
$protectedScope = $localCommercial || $identitySandbox || preg_match('/backup|restor|simulat|identity/i', $filter) || getenv('NEXORA_KEEP_TEST_RUN') === '1';
$root = NexoraEvaluationDatabaseIdentity::ROOT;
$credentials = json_decode(file_get_contents($root.'/admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
$admin = new PDO('mysql:host=127.0.0.1;port=3322;dbname=mysql;charset=utf8mb4', $credentials['username'], $credentials['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$identity = fn () => NexoraEvaluationDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3322], $admin->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(PDO::FETCH_ASSOC), true);
$identity();
if (! $protectedScope) {
    $retentionSweep = new Process([PHP_BINARY, __DIR__.'/nexora-retention-sql.php', '--sweep', '--port=3322', '--apply']);
    $retentionSweep->setTimeout(120)->run();
    if (! $retentionSweep->isSuccessful()) {
        fwrite(STDERR, "Retencion previa pendiente; fixtures no verificados se conservan.\n");
    }
}
NexoraStorageBudget::require($root, 'evaluation-schema-and-tests', getenv('NEXORA_B4_DIAGNOSTIC') === 'cloud-login' ? 67108864 : 1024 ** 3);
if (getenv('NEXORA_B4_DIAGNOSTIC')) {
    if (getenv('NEXORA_B4_DIAGNOSTIC') !== 'cloud-login' || $filter !== 'CloudCommercialExchangeTest' || ! $localCommercial || $localFinancial) {
        throw new LogicException('Only authorized Cloud login diagnostic');
    }
    $diagnostic = B4Supervision::assertRunning('sql-before-fixture');
    $once = fopen($diagnostic['directory'].'/fixture-consumed.json', 'x');
    if (! $once) {
        throw new LogicException('Diagnostic fixture already consumed');
    }
    fwrite($once, json_encode(['id' => $diagnostic['id'], 'at' => gmdate('c')]));
    fclose($once);
}
if (getenv('NEXORA_B4_INTEGRATED') === '6-B4') {
    B4Supervision::assertRunning('sql-before-fixture');
}
$database = 'nexora_test_'.bin2hex(random_bytes(8));
$user = 'nx_eval_'.bin2hex(random_bytes(8));
$password = bin2hex(random_bytes(24));
$quotedUser = $admin->quote($user)."@'127.0.0.1'";
$token = bin2hex(random_bytes(32));
$file = $root.'/runs/'.$database.'.private.json';
$single = '';
if (preg_match('/\A([A-Za-z]+ConcurrencyTest)::(test_[a-z0-9_]+)\z/', $filter, $match)) {
    $single = 'Tests\\Feature\\'.$match[1].'::'.$match[2];
}
$manifest = ['source_digest_at_start' => NexoraRetentionEvidence::sources(), 'database' => $database, 'token' => $token, 'phase' => 'migrating', 'single_case' => $single, 'filter' => $filter, 'created_at' => gmdate(DATE_ATOM)];
if (file_exists($file)) {
    throw new LogicException('No reutilizar esquema/manifiesto.');
}
file_put_contents($file, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
$environment = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3322', 'DB_DATABASE' => $database,
    'DB_USERNAME' => $user, 'DB_PASSWORD' => $password, 'NEXORA_ISOLATED_DATABASE' => $database, 'NEXORA_SQL_EVALUATION' => '6-A2', 'NEXORA_EVAL_RUN_TOKEN' => $token,
    'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'BROADCAST_CONNECTION' => 'null', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4', 'TMP' => $root.'/tmp', 'TEMP' => $root.'/tmp'];
$environment['NEXORA_IDENTITY_SANDBOX'] = $identitySandbox ? '6-A3' : '';
$environment['NEXORA_LAN_SANDBOX'] = $localNetwork ? '6-B2' : '';
$environment['NEXORA_IDENTITY_LOCAL_SANDBOX'] = $localIdentity ? '6-B3' : '';
$environment['NEXORA_COMMERCIAL_LOCAL_SANDBOX'] = $localCommercial ? '6-B4' : '';
$environment['NEXORA_OFFLINE_FINANCIAL_TEST'] = $localFinancial ? '6-B4-D' : '';
$manifest['local_financial'] = $localFinancial;
$manifest['local_commercial'] = $localCommercial;
$manifest['local_identity'] = $localIdentity;
$manifest['local_network'] = $localNetwork;
$manifest['identity_sandbox'] = $identitySandbox;
$createdUser = false;
$status = 1;
try {
    $admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    if (getenv('NEXORA_B4_DIAGNOSTIC') === 'cloud-login') {
        $marker = $diagnostic['directory'].'/fixture-identity.json';
        file_put_contents($marker.'.pending', json_encode(['database' => $database], JSON_THROW_ON_ERROR));
        rename($marker.'.pending', $marker);
    }
    $admin->exec('CREATE USER '.$quotedUser.' IDENTIFIED BY '.$admin->quote($password));
    $createdUser = true;
    $migrationPrivileges = getenv('NEXORA_B4_DIAGNOSTIC') === 'cloud-login' ? 'SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, DROP' : 'ALL PRIVILEGES';
    $admin->exec('GRANT '.$migrationPrivileges.' ON `'.$database.'`.* TO '.$quotedUser);
    $base = [PHP_BINARY, '-d', 'sys_temp_dir='.$root.'/tmp', '-d', 'upload_tmp_dir='.$root.'/tmp'];
    if ($localCommercial) {
        $base = [...$base, '-d', 'extension=sodium'];
    }
    $migration = new Process([...$base, __FILE__, '--migrate-stage'], dirname(__DIR__).'/backend', [...$environment, 'NEXORA_EVAL_STAGE' => 'migrate']);
    $start = microtime(true);
    $migration->setTimeout(240)->run();
    file_put_contents($root.'/runs/'.$database.'.migration.log', $migration->getOutput().$migration->getErrorOutput());
    if (! $migration->isSuccessful()) {
        throw new RuntimeException('Migracion normal fallo; conservar diagnostico '.$database);
    }
    $manifest['migration_seconds'] = round(microtime(true) - $start, 3);
    $run = new PDO('mysql:host=127.0.0.1;port=3322;dbname='.$database.';charset=utf8mb4', $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $row = $run->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(PDO::FETCH_ASSOC);
    NexoraEvaluationDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3322], $row);
    $manifest['migrations'] = (int) $run->query('SELECT COUNT(*) FROM migrations')->fetchColumn();
    if ($manifest['migrations'] !== count(glob(dirname(__DIR__).'/backend/database/migrations/*.php')) + ($identitySandbox ? 1 : 0) + ($localNetwork ? 1 : 0) + ($localIdentity ? count(glob(dirname(__DIR__).'/backend/database/sandbox/identity/*.php')) : 0) + ($localCommercial ? count(glob(dirname(__DIR__).'/backend/database/sandbox/commercial/*.php')) : 0)) {
        throw new RuntimeException('Migraciones incompletas.');
    }
    if (getenv('NEXORA_B4_DIAGNOSTIC') === 'cloud-login') {
        $admin->exec('REVOKE ALL PRIVILEGES ON `'.$database.'`.* FROM '.$quotedUser);
        $admin->exec('GRANT SELECT, INSERT, UPDATE, DELETE ON `'.$database.'`.* TO '.$quotedUser);
        $manifest['diagnostic_id'] = $diagnostic['id'];
        $manifest['dml_only_after_migrations'] = true;
    }
    $manifest['phase'] = 'ready';
    file_put_contents($file, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo 'Laboratorio11.4.14 SOLO3322: '.$database.PHP_EOL;
    $process = new Process([...$base, 'vendor/bin/phpunit', '--testdox', $option], dirname(__DIR__).'/backend', [...$environment, 'NEXORA_EVAL_STAGE' => 'test']);
    $start = microtime(true);
    $status = $process->setTimeout(getenv('NEXORA_B4_INTEGRATED') === '6-B4' && in_array($filter, ['LocalCommercialRuntimeTest', 'CloudCommercialExchangeTest'], true) ? 1500 : ($filter === 'LocalCommercialRuntimeTest' ? 900 : 480))->run(fn ($type, $output) => print ($output));
    $manifest['test_seconds'] = round(microtime(true) - $start, 3);
    $manifest['exit_code'] = $status;
} finally {
    // Release the inspector connection before checking that nobody uses the fixture.
    $run = null;
    if ($createdUser) {
        $identity();
        $admin->exec('DROP USER '.$quotedUser);
    }
    $manifest['account_revoked'] = $createdUser;
    file_put_contents($file, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    if (isset($process)) {
        NexoraRetentionEvidence::close($manifest, $file, 'scripts/evaluate-sql.php', $process->getOutput().$process->getErrorOutput(), (bool) $protectedScope, $admin);
    }
    if ($status === 0 && ! $protectedScope && isset($process)) {
        $cleanup = new Process([PHP_BINARY, __DIR__.'/nexora-retention-sql.php', '--run='.$database, '--port=3322', '--apply']);
        $cleanup->setTimeout(60)->run(fn ($type, $output) => print ($output));
        if (! $cleanup->isSuccessful()) {
            fwrite(STDERR, "Retencion pendiente; esquema conservado para revision.\n");
        }
    } else {
        echo 'Fixture/evidencia conservados por proteccion o fallo: '.$database.PHP_EOL;
    }
}
exit($status);
