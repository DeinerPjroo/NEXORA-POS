<?php

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\MonotonicProcessDrain;

require_once __DIR__.'/B4Attempt10.php';
require_once __DIR__.'/B4DdlClient.php';
require_once __DIR__.'/NexoraEvaluationDatabaseIdentity.php';
require_once __DIR__.'/NexoraRetentionEvidence.php';

// Two explicitly owned NEW fixtures, prepared before the one-shot integral gate.
// No historical schema lookup, reset, wipe, drop or retention sweep.
final class B4Attempt10Fixtures
{
    public static function identifiers(): array
    {
        return ['database' => 'nexora_test_'.bin2hex(random_bytes(8)), 'user' => 'nx_eval_'.bin2hex(random_bytes(8))];
    }

    public static function admin(): PDO
    {
        $s = json_decode(file_get_contents(NexoraEvaluationDatabaseIdentity::ROOT.'/admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
        $p = new PDO('mysql:host=127.0.0.1;port=3322;dbname=mysql;charset=utf8mb4', $s['username'], $s['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        NexoraEvaluationDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3322], $p->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(PDO::FETCH_ASSOC), true);

        return $p;
    }

    private static function slotFile(array $c, string $slot): string
    {
        if (! in_array($slot, ['local', 'cloud'], true)) {
            throw new LogicException('Invalid attempt10 slot');
        }

        return $c['run_root'].'/slot-'.$slot.'.private.json';
    }

    public static function load(string $slot): array
    {
        $c = B4Attempt10::assertRunning('fixture-load');
        $s = json_decode(file_get_contents(self::slotFile($c, $slot)), true, 32, JSON_THROW_ON_ERROR);
        $filter = $slot === 'local' ? 'LocalCommercialRuntimeTest' : 'CloudCommercialExchangeTest';
        if (($s['context_id'] ?? '') !== $c['id'] || ($s['slot'] ?? '') !== $slot || ($s['filter'] ?? '') !== $filter || ! preg_match('/\Anexora_test_[a-f0-9]{16}\z/', $s['database'] ?? '') || ($s['environment']['DB_PORT'] ?? '') !== '3322' || ($s['environment']['DB_HOST'] ?? '') !== '127.0.0.1' || ($s['environment']['DB_DATABASE'] ?? '') !== $s['database'] || ($s['environment']['NEXORA_ISOLATED_DATABASE'] ?? '') !== $s['database'] || ($s['manifest'] ?? '') !== NexoraEvaluationDatabaseIdentity::ROOT.'/runs/'.$s['database'].'.private.json') {
            throw new RuntimeException('Invalid prepared fixture');
        }
        $m = json_decode(file_get_contents($s['manifest']), true, 512, JSON_THROW_ON_ERROR);
        if (($m['attempt10_id'] ?? '') !== $c['id'] || ($m['filter'] ?? '') !== $filter || ($m['phase'] ?? '') !== 'ready' || ($m['account_revoked'] ?? true) !== false || ! hash_equals($m['token'], $s['environment']['NEXORA_EVAL_RUN_TOKEN'])) {
            throw new RuntimeException('Prepared fixture not ready');
        }

        return $s;
    }

    public static function prepare(string $slot): void
    {
        $c = B4Attempt10::assertRunning('fixture-prepare');
        B4Attempt10::assertStorage();
        $file = self::slotFile($c, $slot);
        if (file_exists($file)) {
            throw new RuntimeException('Fixture slot already consumed');
        }
        $p = self::admin();
        ['database' => $db, 'user' => $user] = self::identifiers();
        $password = bin2hex(random_bytes(24));
        $token = bin2hex(random_bytes(32));
        $root = NexoraEvaluationDatabaseIdentity::ROOT;
        $manifest = $root.'/runs/'.$db.'.private.json';
        $filter = $slot === 'local' ? 'LocalCommercialRuntimeTest' : 'CloudCommercialExchangeTest';
        $env = ['APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3322', 'DB_DATABASE' => $db, 'DB_USERNAME' => $user, 'DB_PASSWORD' => $password, 'NEXORA_ISOLATED_DATABASE' => $db, 'NEXORA_SQL_EVALUATION' => '6-A2', 'NEXORA_EVAL_RUN_TOKEN' => $token, 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'BROADCAST_CONNECTION' => 'null', 'MAIL_MAILER' => 'array', 'NEXORA_BLOCK_EXTERNAL_HTTP' => '1', 'BCRYPT_ROUNDS' => '4', 'TMP' => $root.'/tmp', 'TEMP' => $root.'/tmp', 'NEXORA_LAN_SANDBOX' => '6-B2', 'NEXORA_IDENTITY_LOCAL_SANDBOX' => '6-B3', 'NEXORA_COMMERCIAL_LOCAL_SANDBOX' => '6-B4', 'NEXORA_OFFLINE_FINANCIAL_TEST' => $slot === 'local' ? '6-B4-D' : ''];
        $m = ['source_digest_at_start' => NexoraRetentionEvidence::sources(), 'database' => $db, 'token' => $token, 'phase' => 'migrating', 'single_case' => '', 'filter' => $filter, 'created_at' => gmdate(DATE_ATOM), 'attempt10_id' => $c['id'], 'local_financial' => $slot === 'local', 'local_commercial' => true, 'local_identity' => true, 'local_network' => true, 'identity_sandbox' => false, 'account_revoked' => false];
        $s = ['context_id' => $c['id'], 'slot' => $slot, 'filter' => $filter, 'database' => $db, 'user' => $user, 'password' => $password, 'manifest' => $manifest, 'environment' => $env];
        file_put_contents($file, json_encode($s, JSON_THROW_ON_ERROR));
        B4Attempt10::registerResource($manifest);
        file_put_contents($manifest, json_encode($m, JSON_THROW_ON_ERROR));
        $q = $p->quote($user)."@'127.0.0.1'";
        $created = false;
        $log = $root.'/runs/'.$db.'.migration.log';
        B4Attempt10::registerResource($log);
        file_put_contents($log, '');
        $channel = B4DdlClient::issue($c, 'provider', $slot, $db);
        $ddl = B4DdlClient::connect($channel, $p);
        try {
            $ddl->before('provider:create');
            B4Attempt10::registerResource($root.'/data/'.$db);
            $p->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $p->exec('CREATE USER '.$q.' IDENTIFIED BY '.$p->quote($password));
            $created = true;
            $p->exec('GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,REFERENCES,DROP ON `'.$db.'`.* TO '.$q);
            $ddl->after('provider:create');
            $ddl->finish();
            $migrationChannel = B4DdlClient::issue($c, 'migrator', $slot, $db);
            $migration = new Process([PHP_BINARY, '-d', 'extension=sodium', dirname(__DIR__).'/evaluate-sql.php', '--migrate-stage'], dirname(__DIR__, 2).'/backend', [...$env, 'NEXORA_EVAL_STAGE' => 'migrate', 'NEXORA_B4_DDL_CHANNEL' => $migrationChannel]);
            $start = microtime(true);
            require_once __DIR__.'/B4InfrastructureTime.php';
            $migrationSeconds = B4InfrastructureTime::profile($c) ? 480 : 240;
            B4InfrastructureTime::admit($c, $migrationSeconds * 1000 + 90000, 'migration-'.$slot);
            $migration->setTimeout($migrationSeconds)->run();
            file_put_contents($log, $migration->getOutput().$migration->getErrorOutput());
            if (! $migration->isSuccessful()) {
                throw new RuntimeException('Attempt10 preparation migration failed');
            }
            $n = (int) $p->query('SELECT COUNT(*) FROM `'.$db.'`.migrations')->fetchColumn();
            if ($n !== 125) {
                throw new RuntimeException('Expected125 migrations');
            }
            B4Attempt10::assertRunning('fixture-finalize');
            $finalChannel = B4DdlClient::issue($c, 'provider', $slot, $db);
            $finalDdl = B4DdlClient::connect($finalChannel, $p);
            $finalDdl->before('provider:finalize');
            $p->exec('REVOKE ALL PRIVILEGES ON `'.$db.'`.* FROM '.$q);
            $p->exec('GRANT SELECT,INSERT,UPDATE,DELETE ON `'.$db.'`.* TO '.$q);
            $finalDdl->after('provider:finalize');
            $finalDdl->finish();
            $m['phase'] = 'ready';
            $m['migrations'] = $n;
            $m['migration_seconds'] = round(microtime(true) - $start, 3);
            $m['dml_only_after_migrations'] = true;
            file_put_contents($manifest, json_encode($m, JSON_THROW_ON_ERROR));
        } catch (Throwable $e) {
            if ($created) {
                try {
                    $p->exec('DROP USER '.$q);
                    $m['account_revoked'] = true;
                } catch (Throwable $secondary) {
                    file_put_contents($c['run_root'].'/fixture-cleanup-secondary.jsonl', json_encode(['component' => 'account', 'error_class' => get_class($secondary)], JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
                }
            }file_put_contents($manifest, json_encode($m, JSON_THROW_ON_ERROR));
            throw $e;
        }
    }

    public static function verify(?string $only = null): void
    {
        $c = B4Attempt10::assertRunning('fixture-verify');
        $slots = [];
        foreach ($only === null ? ['local', 'cloud'] : [$only] as $slot) {
            $s = self::load($slot);
            $e = $s['environment'];
            $p = new PDO('mysql:host=127.0.0.1;port=3322;dbname='.$s['database'].';charset=utf8mb4', $e['DB_USERNAME'], $e['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $row = $p->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(PDO::FETCH_ASSOC);
            NexoraEvaluationDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3322], $row);
            foreach ($p->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
                if (preg_match('/GRANT (?:ALL PRIVILEGES|.*\b(?:CREATE|DROP|ALTER|INDEX|TRIGGER|EVENT)\b)/', $grant)) {
                    throw new RuntimeException('Prepared fixture must be DML only');
                }
            }
            $slots[$slot] = ['database' => $s['database'], 'migrations' => (int) $p->query('SELECT COUNT(*) FROM migrations')->fetchColumn(), 'authenticated' => true, 'dml_only' => true];
        }
        if ($only !== null) {
            file_put_contents($c['run_root'].'/fixture-verification-'.$only.'.json', json_encode($slots, JSON_THROW_ON_ERROR));

            return;
        }
        $local = self::load('local');
        $cloud = self::load('cloud');
        if ($local['database'] === $cloud['database'] || $local['user'] === $cloud['user'] || $local['environment']['APP_KEY'] === $cloud['environment']['APP_KEY']) {
            throw new RuntimeException('Fixtures must be independent');
        }
        file_put_contents($c['run_root'].'/fixture-verification.json', json_encode($slots, JSON_THROW_ON_ERROR));
    }

    public static function owner(): void
    {
        $c = B4Attempt10::assertRunning('fixture-owner');
        $s = self::load('local');
        foreach ($s['environment'] as $k => $v) {
            putenv($k.'='.$v);
            $_ENV[$k] = $_SERVER[$k] = $v;
        }
        $app = require dirname(__DIR__, 2).'/backend/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        $f = $c['run_root'].'/local-owner.private.json';
        if (file_exists($f)) {
            throw new RuntimeException('Owner already prepared');
        }
        PermissionCatalog::seed();
        $pass = bin2hex(random_bytes(20));
        $u = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO B4 intento10', 'business_type' => 'restaurant', 'branch_name' => 'Lab', 'name' => 'Owner ficticio', 'email' => Str::uuid().'@example.test', 'password' => $pass]);
        $branch = (int) DB::table('branches')->where('tenant_id', $u->tenant_id)->value('id');
        file_put_contents($f, json_encode(['id' => $u->id, 'tenant' => $u->tenant_id, 'branch' => $branch, 'password' => $pass], JSON_THROW_ON_ERROR));
        $row = DB::selectOne('SELECT @@datadir datadir,@@version version,@@innodb_force_recovery recovery');
        $input = ['tenant' => $u->tenant_id, 'branch' => $branch, 'mode' => 'isolated-test', 'identityExperiment' => true, 'commercialExperiment' => true, 'http' => 5218, 'backend' => 8038, 'control' => 5297, 'network' => ['version' => 1, 'interfaces' => [], 'port' => 5468, 'discovery' => false], 'sql' => ['host' => '127.0.0.1', 'port' => 3322, 'database' => $s['database'], ...(array) $row], 'environment' => array_intersect_key($s['environment'], array_flip(['DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'NEXORA_EVAL_RUN_TOKEN']))];
        file_put_contents($c['run_root'].'/local-install.private.json', json_encode($input, JSON_THROW_ON_ERROR));
    }

    public static function execute(array $argv): int
    {
        $c = B4Attempt10::assertRunning('fixture-execute');
        $filter = substr($argv[1] ?? '', 9);
        $slot = match ($filter) {
            'LocalCommercialRuntimeTest' => 'local','CloudCommercialExchangeTest' => 'cloud',default => throw new LogicException('Only two registered integral filters')
        };
        if (count($argv) !== 3 || ($argv[1] ?? '') !== '--filter='.$filter || ($argv[2] ?? '') !== ($slot === 'local' ? '--local-financial' : '--local-commercial')) {
            throw new LogicException('Attempt10 test arguments mismatch');
        }
        $s = self::load($slot);
        $once = fopen($c['run_root'].'/'.$slot.'-test-started.json', 'x');
        if (! $once) {
            throw new RuntimeException('Prepared test already consumed');
        }fwrite($once, json_encode(['id' => $c['id'], 'slot' => $slot]));
        fclose($once);
        $m = json_decode(file_get_contents($s['manifest']), true, 512, JSON_THROW_ON_ERROR);
        $p = self::admin();
        $status = 1;
        $process = null;
        $primary = null;
        try {
            require_once __DIR__.'/B4InfrastructureTime.php';
            if ($slot === 'local' && B4InfrastructureTime::profile($c)) {
                B4InfrastructureTime::admit($c, 1650000, 'integral-child-and-drain');
                B4InfrastructureTime::startChild($c);
            }
            $process = new Process([PHP_BINARY, '-d', 'extension=sodium', 'vendor/bin/phpunit', '--testdox', '--filter='.$filter], dirname(__DIR__, 2).'/backend', [...$s['environment'], 'NEXORA_EVAL_STAGE' => 'test']);
            $start = microtime(true);
            $status = $process->setTimeout(1500)->run(fn ($type, $output) => print ($output));
            $m['test_seconds'] = round(microtime(true) - $start, 3);
            $m['exit_code'] = $status;
        } catch (Throwable $error) {
            $primary = $error;
            $m['exit_code'] = 1;
            $m['error_class'] = get_class($error);
            throw $error;
        } finally {
            MonotonicProcessDrain::cleanup($primary, [
                'account' => function () use ($p, $s, &$m) {
                    $p->exec('DROP USER '.$p->quote($s['user'])."@'127.0.0.1'");
                    $m['account_revoked'] = true;
                    file_put_contents($s['manifest'], json_encode($m, JSON_THROW_ON_ERROR));
                },
                'evidence' => function () use (&$m, $s, $process, $p) {
                    if ($process) {
                        B4Attempt10::registerResource($s['manifest'].'.result.log');
                        NexoraRetentionEvidence::close($m, $s['manifest'], 'scripts/evaluate-sql.php', $process->getOutput().$process->getErrorOutput(), true, $p);
                    }
                },
            ], function ($name, Throwable $error) use ($c) {
                file_put_contents($c['run_root'].'/fixture-cleanup-secondary.jsonl', json_encode(['component' => $name, 'error_class' => get_class($error)], JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
            });
        }

        return $status;
    }

    public static function revokePrepared(): void
    {
        $c = B4Attempt10::context();
        $p = self::admin();
        foreach (['local', 'cloud'] as $slot) {
            $f = self::slotFile($c, $slot);
            if (! is_file($f)) {
                continue;
            }$s = json_decode(file_get_contents($f), true, 32, JSON_THROW_ON_ERROR);
            $m = json_decode(file_get_contents($s['manifest']), true, 512, JSON_THROW_ON_ERROR);
            if (($m['account_revoked'] ?? false) === true) {
                continue;
            }$p->exec('DROP USER IF EXISTS '.$p->quote($s['user'])."@'127.0.0.1'");
            $m['account_revoked'] = true;
            file_put_contents($s['manifest'], json_encode($m, JSON_THROW_ON_ERROR));
        }
    }
}
