<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/NexoraDatabaseIdentity.php';
require __DIR__.'/lib/NexoraStorageBudget.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$action = $argv[1] ?? 'status';
try {
    if (! in_array($action, ['status', 'backup', 'stop', 'migrations', 'migrate'], true) || app()->configurationIsCached()) {
        throw new LogicException('Accion invalida o configuracion cacheada.');
    }
    $secrets = json_decode(file_get_contents(__DIR__.'/../.runtime/database-credentials.private.json'), true, 512, JSON_THROW_ON_ERROR)['admin'];
    $driver = config('database.default');
    config(['database.connections.'.$driver.'.username' => $secrets['username'], 'database.connections.'.$driver.'.password' => $secrets['password']]);
    DB::purge($driver);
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
        echo "Apagado ordenado solicitado exclusivamente a Nexora3323.\n";
    } else {
        if ($action === 'migrate') {
            $applied = $connection->table('migrations')->pluck('migration')->all();
            $files = array_map(fn ($file) => basename($file, '.php'), glob(__DIR__.'/../backend/database/migrations/*.php'));
            $pending = array_values(array_diff($files, $applied));
            $reviewed = ['2026_12_11_000089_create_cloud_subscriptions', '2026_12_11_000090_create_cloud_subscription_transitions', '2026_12_11_000091_create_cloud_subscription_graces', '2026_12_11_000092_unique_cloud_subscription_period_tenant', '2026_12_12_000093_create_cloud_license_exceptions', '2026_12_12_000094_create_pos_terminals', '2026_12_12_000095_create_pos_terminal_bindings', '2026_12_12_000096_add_operational_commercial_context', '2026_12_12_000097_add_cash_completion_scope', '2026_12_12_000098_add_payment_method_configuration', '2026_12_12_000099_create_payment_instruments', '2026_12_12_000100_create_private_payment_evidence', '2026_12_12_000101_create_payment_capture_tokens', '2026_12_12_000102_create_payment_capture_devices', '2026_12_13_000103_create_payment_verifications', '2026_12_14_000104_add_explicit_tip_allocations', '2026_12_14_000105_add_payment_report_permissions', '2026_12_15_000106_index_simulation_audit_receipts', '2026_12_15_000107_create_cloud_billing', '2026_12_16_000108_create_support_tickets', '2026_12_16_000109_create_support_attachments', '2026_12_16_000110_create_support_reads', '2026_12_16_000111_create_support_authorizations', '2026_12_16_000112_create_commercial_website', '2026_12_22_000116_add_cloud_mfa'];
            if (! $pending) {
                echo "No hay migraciones pendientes.\n";
                exit(0);
            }
            if (array_diff($pending, $reviewed)) {
                throw new LogicException('Solo migraciones revisadas explicitamente; otras requieren revision antes de aplicarse.');
            }
        }
        if ($connection->table('information_schema.TABLES')->where('TABLE_SCHEMA', 'nexora_pos')->where('TABLE_TYPE', 'BASE TABLE')->where('ENGINE', '<>', 'InnoDB')->exists()) {
            throw new LogicException('Respaldo transaccional exige tablas InnoDB.');
        }
        $folder = __DIR__.'/../.runtime/backups';
        $allocated = (int) $connection->table('information_schema.TABLES')->where('TABLE_SCHEMA', 'nexora_pos')->selectRaw('COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) n')->value('n');
        NexoraStorageBudget::require(dirname(__DIR__), 'operational-logical-backup', $allocated * 3 + 128 * 1024 ** 2, 'recovery');
        if (! is_dir($folder) && ! mkdir($folder, 0700, true)) {
            throw new RuntimeException('No se pudo crear destino de respaldo.');
        }
        $file = $folder.'/nexora_pos-'.date('Ymd-His').'-'.bin2hex(random_bytes(4)).'.sql';
        $config = $connection->getConfig();
        $process = new Process([
            'C:/xampp/htdocs/NEXORA POS/.runtime/mariadb-official-11.4.14-a2/distribution/mariadb-11.4.14-winx64/bin/mariadb-dump.exe', '--no-defaults', '--protocol=tcp', '--host=127.0.0.1', '--port=3323',
            '--user='.$config['username'], '--single-transaction', '--quick', '--no-tablespaces', '--routines', '--events', '--triggers',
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
        if (! hash_equals(trim(file_get_contents($file.'.sha256')), hash_file('sha256', $file))) {
            throw new RuntimeException('El respaldo no supera la comprobacion SHA256.');
        }
        echo 'Respaldo terminado: '.$file.PHP_EOL;
        if ($action === 'migrate') {
            NexoraDatabaseIdentity::inspect($connection);
            $status = Artisan::call('migrate', ['--path' => array_map(fn ($migration) => 'database/migrations/'.$migration.'.php', $pending)]);
            echo Artisan::output();
            exit($status);
        }
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Operacion detenida. No se verifico/completo la instancia privada3323: '.get_class($error).PHP_EOL);
    exit(1);
}
