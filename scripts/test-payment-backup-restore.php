<?php

// Privileged provisioning test ONLY on the existing isolated 3320 engine.
// The ordinary test runner and its restricted accounts remain unchanged.
use App\Domains\Operations\SqlBackup;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/NexoraTestDatabaseIdentity.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
try {
    if (app()->configurationIsCached() || disk_free_space(__DIR__.'/..') < 1024 ** 3) {
        throw new LogicException('Uncached configuration and at least 1 GiB free required.');
    }
    $driver = config('database.default');
    if (! in_array($driver, ['mysql', 'mariadb'], true)) {
        throw new LogicException('SQL driver required.');
    }
    $credentials = json_decode(file_get_contents(__DIR__.'/../.runtime/sql-test3320/admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
    config(['database.connections.'.$driver.'.host' => '127.0.0.1', 'database.connections.'.$driver.'.port' => 3320,
        'database.connections.'.$driver.'.database' => 'mysql', 'database.connections.'.$driver.'.url' => null,
        'database.connections.'.$driver.'.username' => $credentials['username'], 'database.connections.'.$driver.'.password' => $credentials['password'],
        'app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => [], 'app.cipher' => 'AES-256-CBC']);
    DB::purge($driver);
    NexoraTestDatabaseIdentity::inspect(DB::connection(), true);
    $source = 'nexora_test_'.bin2hex(random_bytes(8));
    DB::statement('CREATE DATABASE `'.$source.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    config(['database.connections.'.$driver.'.database' => $source]);
    DB::purge($driver);
    NexoraTestDatabaseIdentity::inspect(DB::connection());
    DB::statement('CREATE TABLE backup_tenants (id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    DB::statement('CREATE TABLE backup_probe (id BIGINT UNSIGNED PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, amount DECIMAL(19,4) NOT NULL, FOREIGN KEY (tenant_id) REFERENCES backup_tenants(id)) ENGINE=InnoDB');
    DB::statement('CREATE TABLE payment_evidence (id BIGINT UNSIGNED PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, stored_path VARCHAR(200) NOT NULL, byte_size BIGINT UNSIGNED NOT NULL, sha256 CHAR(64) NOT NULL, FOREIGN KEY (tenant_id) REFERENCES backup_tenants(id)) ENGINE=InnoDB');
    DB::table('backup_tenants')->insert(['id' => 1]);
    DB::table('backup_probe')->insert(['id' => 1, 'tenant_id' => 1, 'amount' => '123456789.0101']);
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nexora-payment-restore-'.bin2hex(random_bytes(8));
    mkdir($root.'/catalog', 0700, true);
    mkdir($root.'/evidence', 0700);
    file_put_contents($root.'/catalog/item.jpg', 'synthetic-catalog');
    $proof = 'synthetic-private-proof-'.bin2hex(random_bytes(32));
    file_put_contents($root.'/evidence/proof.jpg', $proof);
    DB::table('payment_evidence')->insert(['id' => 1, 'tenant_id' => 1, 'stored_path' => 'proof.jpg', 'byte_size' => strlen($proof), 'sha256' => hash('sha256', $proof)]);
    config(['filesystems.disks.catalog.root' => $root.'/catalog', 'filesystems.disks.catalog.driver' => 'local', 'filesystems.disks.payment_evidence.root' => $root.'/evidence', 'filesystems.disks.payment_evidence.driver' => 'local']);
    $temporaryAccountsBefore = DB::table('mysql.user')->where('User', 'like', 'nxr\_%')->count();
    $password = bin2hex(random_bytes(32));
    $binary = PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/' : '';
    $suffix = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
    $archive = app(SqlBackup::class)->create($root, $password, $binary.'mysqldump'.$suffix);
    $result = app(SqlBackup::class)->restore($archive, $root, $password, $binary.'mysql'.$suffix);
    if (! preg_match('/\Anexora_restore_[a-f0-9]{16}\z/', $result['database'])) {
        throw new LogicException('Unexpected restore destination.');
    }
    $copy = new PDO('mysql:host=127.0.0.1;port=3320;dbname='.$result['database'].';charset=utf8mb4', $credentials['username'], $credentials['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $checks = [
        'money_exact' => $copy->query('SELECT amount FROM backup_probe')->fetchColumn() === '123456789.0101',
        'evidence_rows' => (int) $copy->query('SELECT COUNT(*) FROM payment_evidence')->fetchColumn() === 1,
        'private_bytes' => file_get_contents($result['directory'].'/payment-evidence/proof.jpg') === $proof,
        'private_hash' => hash_file('sha256', $result['directory'].'/payment-evidence/proof.jpg') === $copy->query('SELECT sha256 FROM payment_evidence')->fetchColumn(),
        'catalog_bytes' => file_get_contents($result['directory'].'/catalog/item.jpg') === 'synthetic-catalog',
        'source_unchanged' => DB::getDatabaseName() === $source && DB::table('backup_probe')->value('amount') === '123456789.0101',
        'accounts_restored' => DB::table('mysql.user')->where('User', 'like', 'nxr\_%')->count() === $temporaryAccountsBefore,
    ];
    try {
        $copy->exec('INSERT INTO backup_probe VALUES (2,999,1)');
        $checks['tenant_fk'] = false;
    } catch (PDOException $error) {
        $checks['tenant_fk'] = $error->getCode() === '23000';
    }
    $keys = json_decode(file_get_contents($result['directory'].'/keys.json'), true, 512, JSON_THROW_ON_ERROR);
    $checks['synthetic_key_preserved'] = $keys['key'] === config('app.key');
    if (in_array(false, $checks, true)) {
        throw new RuntimeException('A restore check failed.');
    }
    echo json_encode(['status' => 'passed', 'port' => 3320, 'source_preserved' => $source, 'restore_preserved' => $result['database'], 'checks' => $checks], JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Payment backup restore failed: '.get_class($error).'. Destinations preserved; no database deleted.'.PHP_EOL);
    exit(1);
}
