<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

// Usa las credenciales locales sin imprimirlas y prueba SOLO una base nueva de nombre aleatorio.
$testArguments = array_slice($argv, 1);
if (count($testArguments) > 1 || (isset($testArguments[0]) && ! preg_match('/\A--filter=[A-Za-z0-9_:|.]{1,200}\z/', $testArguments[0]))) {
    fwrite(STDERR, "Uso: php scripts/test-mysql.php [--filter=NombreDePrueba]\n");
    exit(2);
}
require __DIR__.'/../backend/vendor/autoload.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$driver = config('database.default');
if (! in_array($driver, ['mysql', 'mariadb'], true)) {
    fwrite(STDERR, "Configura MySQL o MariaDB en backend/.env antes de esta prueba.\n");
    exit(1);
}
if (app()->configurationIsCached()) {
    fwrite(STDERR, "Ejecuta php artisan config:clear antes de probar para aislar la conexión.\n");
    exit(1);
}
require_once __DIR__.'/lib/NexoraTestDatabaseIdentity.php';
require_once __DIR__.'/lib/NexoraStorageBudget.php';
require_once __DIR__.'/lib/NexoraRetentionEvidence.php';
$secrets = json_decode(file_get_contents(NexoraTestDatabaseIdentity::ROOT.'/admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
config(['database.connections.'.$driver.'.host' => '127.0.0.1', 'database.connections.'.$driver.'.port' => NexoraTestDatabaseIdentity::PORT,
    'database.connections.'.$driver.'.database' => 'mysql', 'database.connections.'.$driver.'.url' => null,
    'database.connections.'.$driver.'.username' => $secrets['username'], 'database.connections.'.$driver.'.password' => $secrets['password']]);
DB::purge($driver);
$connection = DB::connection();
$config = $connection->getConfig();
NexoraTestDatabaseIdentity::inspect($connection, true);
$testUser = 'nx_run_'.bin2hex(random_bytes(8));
$testPassword = bin2hex(random_bytes(24));
$quotedUser = $connection->getPdo()->quote($testUser)."@'127.0.0.1'";
$userCreated = false;
$userRevoked = false;
$database = 'nexora_test_'.bin2hex(random_bytes(8));
$created = false;
$status = 1;
$testTimeout = $testArguments ? 180 : 600;
$protectedScope = ! $testArguments || preg_match('/backup|restor|simulat|identity/i', $testArguments[0]) || getenv('NEXORA_KEEP_TEST_RUN') === '1';
$retentionRoot = NexoraTestDatabaseIdentity::ROOT.'/runs';
$retentionFile = $retentionRoot.'/'.$database.'.private.json';
$retention = ['source_digest_at_start' => NexoraRetentionEvidence::sources(), 'database' => $database, 'phase' => 'migrating', 'filter' => isset($testArguments[0]) ? substr($testArguments[0], 9) : '@all', 'created_at' => gmdate(DATE_ATOM)];
try {
    $retentionSweep = new Process([PHP_BINARY, __DIR__.'/nexora-retention-sql.php', '--sweep', '--port=3321', '--apply']);
    $retentionSweep->setTimeout(120)->run();
    if (! $retentionSweep->isSuccessful()) {
        fwrite(STDERR, "Retencion previa pendiente; fixtures no verificados se conservan.\n");
    }
    NexoraStorageBudget::require(dirname(__DIR__), 'native-sql-schema-and-tests', 1024 ** 3);
    if (! is_dir($retentionRoot)) {
        mkdir($retentionRoot, 0700, true);
    }
    if (file_exists($retentionFile)) {
        throw new LogicException('Existing run registry must be preserved');
    }
    file_put_contents($retentionFile, json_encode($retention, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    // CREATE sin IF NOT EXISTS: jamás reutilizar ni limpiar una base anterior.
    $connection->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $created = true;
    $connection->statement('CREATE USER '.$quotedUser.' IDENTIFIED BY '.$connection->getPdo()->quote($testPassword));
    $userCreated = true;
    $connection->statement('GRANT ALL PRIVILEGES ON `'.$database.'`.* TO '.$quotedUser);
    echo 'Pruebas en motor3321/datadir propio, base '.$database.PHP_EOL;
    $process = new Process([PHP_BINARY, 'vendor/bin/phpunit', '--testdox', ...$testArguments], __DIR__.'/../backend', [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => $driver, 'DB_URL' => '',
        'DB_HOST' => (string) $config['host'], 'DB_PORT' => (string) $config['port'],
        'DB_USERNAME' => $testUser, 'DB_PASSWORD' => $testPassword,
        'DB_DATABASE' => $database, 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array',
        'NEXORA_ISOLATED_DATABASE' => $database,
        'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4', 'BROADCAST_CONNECTION' => 'null',
    ]);
    $process->setTimeout($testTimeout);
    $status = $process->run(fn ($type, $output) => print ($output));
} catch (ProcessTimedOutException $error) {
    fwrite(STDERR, 'La ejecución excedió el límite de '.$testTimeout.' segundos; sus resultados son parciales.'.PHP_EOL);
} catch (Throwable $error) {
    fwrite(STDERR, "No se completó la prueba. Verifica conexión y permiso para crear una base temporal.\n");
    fwrite(STDERR, 'Diagnóstico: '.get_class($error).' (código '.$error->getCode().')'.PHP_EOL);
} finally {
    if ($userCreated) {
        try {
            NexoraTestDatabaseIdentity::inspect($connection, true);
            $connection->statement('DROP USER '.$quotedUser);
            $userRevoked = true;
        } catch (Throwable) {
            fwrite(STDERR, "No se confirmo la revocacion de la cuenta temporal del motor3321.\n");
            $status = 1;
        }
    }
    if ($created && preg_match('/^nexora_test_[a-f0-9]{16}$/D', $database)) {
        try {
            $retention['migrations'] = (int) $connection->selectOne('SELECT COUNT(*) n FROM `'.$database.'`.migrations')->n;
            $retention['phase'] = 'ready';
            $retention['exit_code'] = $status;
            $retention['account_revoked'] = $userRevoked;
            if (isset($process)) {
                NexoraRetentionEvidence::close($retention, $retentionFile, 'scripts/test-mysql.php', $process->getOutput().$process->getErrorOutput(), (bool) $protectedScope, $connection->getPdo());
            }
            if ($status === 0 && ! $protectedScope && isset($process)) {
                $cleanup = new Process([PHP_BINARY, __DIR__.'/nexora-retention-sql.php', '--run='.$database, '--port=3321', '--apply']);
                $cleanup->setTimeout(60)->run(fn ($type, $output) => print ($output));
                if (! $cleanup->isSuccessful()) {
                    fwrite(STDERR, "Retencion pendiente; esquema conservado.\n");
                }
            }
        } catch (Throwable) {
            fwrite(STDERR, "Fixture conservado: retencion sin verificar; no borrar automaticamente.\n");
        }
    }
}
exit($status);
