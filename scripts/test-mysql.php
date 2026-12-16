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
$database = 'nexora_test_'.bin2hex(random_bytes(8));
$created = false;
$status = 1;
$testTimeout = $testArguments ? 180 : 600;
try {
    if (disk_free_space(__DIR__.'/..') < 1024 * 1024 * 1024) {
        throw new LogicException('Pruebas suspendidas para conservar al menos1GiB libre.');
    }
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
        } catch (Throwable) {
            fwrite(STDERR, "No se confirmo la revocacion de la cuenta temporal del motor3321.\n");
            $status = 1;
        }
    }
    // La instrucción de continuidad prohíbe DROP DATABASE, incluso para pruebas.
    if ($created && preg_match('/^nexora_test_[a-f0-9]{16}$/D', $database)) {
        echo 'Base aislada conservada: '.$database.'. No se ejecutó DROP DATABASE ni se modificó la base de Nexora.'.PHP_EOL;
    }
}
exit($status);
