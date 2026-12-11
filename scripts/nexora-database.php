<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/NexoraDatabaseIdentity.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$action = $argv[1] ?? 'status';
try {
    if (! in_array($action, ['status', 'backup', 'stop', 'migrations'], true) || app()->configurationIsCached()) {
        throw new LogicException('Accion invalida o configuracion cacheada.');
    }
    $connection = DB::connection();
    $identity = NexoraDatabaseIdentity::inspect($connection);
    if ($action === 'status') {
        echo json_encode($identity, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
    } elseif ($action === 'migrations') {
        $status = Artisan::call('migrate:status');
        echo Artisan::output();
        exit($status);
    } elseif ($action === 'stop') {
        $connection->unprepared('SHUTDOWN');
        echo "Apagado ordenado solicitado exclusivamente a Nexora3318.\n";
    } else {
        $folder = __DIR__.'/../.runtime/backups';
        if (! is_dir($folder) && ! mkdir($folder, 0700, true)) {
            throw new RuntimeException('No se pudo crear destino de respaldo.');
        }
        $file = $folder.'/nexora_pos-'.date('Ymd-His').'-'.bin2hex(random_bytes(4)).'.sql';
        $config = $connection->getConfig();
        $process = new Process([
            'C:/xampp/mysql/bin/mysqldump.exe', '--no-defaults', '--protocol=tcp', '--host=127.0.0.1', '--port=3318',
            '--user='.$config['username'], '--single-transaction', '--quick', '--routines', '--events', '--triggers',
            '--result-file='.$file.'.partial', 'nexora_pos',
        ], null, ['MYSQL_PWD' => (string) $config['password']]);
        $process->setTimeout(300);
        $process->run();
        if (! $process->isSuccessful() || ! is_file($file.'.partial') || filesize($file.'.partial') === 0) {
            throw new RuntimeException('Respaldo incompleto: conservar .partial para diagnostico; no restaurar.');
        }
        if (! rename($file.'.partial', $file)) {
            throw new RuntimeException('No se pudo finalizar respaldo.');
        }
        file_put_contents($file.'.sha256', hash_file('sha256', $file).PHP_EOL);
        echo 'Respaldo terminado: '.$file.PHP_EOL;
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Operacion detenida. No se verifico/completo la instancia privada3318: '.get_class($error).PHP_EOL);
    exit(1);
}
