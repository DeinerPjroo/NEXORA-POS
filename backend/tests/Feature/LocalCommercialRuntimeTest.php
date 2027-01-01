<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\MonotonicProcessDrain;
use Tests\TestCase;

final class LocalCommercialRuntimeTest extends TestCase
{
    public function test_separated_cloud_provisioning_dpapi_receipts_restart_and_restore_fail_closed(): void
    {
        $root = realpath(base_path('..'));
        $node = 'C:/Program Files/nodejs/node.exe';
        PermissionCatalog::seed();
        $prepared = null;
        if (getenv('NEXORA_B4_ATTEMPT') === '10') {
            require_once $root.'/scripts/lib/B4Attempt10.php';
            $scope = \B4Attempt10::assertRunning('local-test-prepared');
            $prepared = json_decode(file_get_contents($scope['run_root'].'/package-ready.private.json'), true, 32, JSON_THROW_ON_ERROR);
            $actor = json_decode(file_get_contents($scope['run_root'].'/local-owner.private.json'), true, 32, JSON_THROW_ON_ERROR);
            $pass = $actor['password'];
            $owner = User::findOrFail($actor['id']);
            $this->assertSame(DB::getDatabaseName(), $prepared['database']);
        } else {
            $pass = bin2hex(random_bytes(20));
            $owner = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO B4 local', 'business_type' => 'restaurant', 'branch_name' => 'Lab', 'name' => 'Owner ficticio', 'email' => Str::uuid().'@example.test', 'password' => $pass]);
        }
        $branch = (int) DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $operator = $owner;
        $operatorPass = $pass;
        if (in_array(getenv('NEXORA_B4_ATTEMPT'), ['7', '8', '9', '10'], true)) {
            $operatorPass = bin2hex(random_bytes(20));
            $operator = new User;
            $operator->forceFill(['tenant_id' => $owner->tenant_id, 'role_id' => $owner->role_id, 'name' => 'SIMULADO operador MFA independiente', 'email' => Str::uuid().'@example.test', 'password' => $operatorPass, 'is_active' => true, 'all_branches' => true]);
            $operator->save();
        }
        $sql = config('database.connections.mysql');
        $credentials = json_decode(file_get_contents($root.'/.runtime/sql-eval6a2-11.4.14-3322/admin.private.json'), true);
        $adminSql = new \PDO('mysql:host=127.0.0.1;port=3322;dbname=mysql', $credentials['username'], $credentials['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        \NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        $account = $adminSql->quote($sql['username'])."@'127.0.0.1'";
        $db = DB::getDatabaseName();
        $adminSql->exec('REVOKE ALL PRIVILEGES ON `'.$db.'`.* FROM '.$account);
        $adminSql->exec('GRANT SELECT,INSERT,UPDATE,DELETE ON `'.$db.'`.* TO '.$account);
        $adminSql = null;
        $identity = (array) DB::selectOne('SELECT @@datadir datadir,@@version version,@@innodb_force_recovery recovery');
        $dir = $root.'/.runtime/b4-exchange-'.bin2hex(random_bytes(8));
        if (getenv('NEXORA_B4_ATTEMPT') === '10') {
            \B4Attempt10::registerResource($dir);
        }
        mkdir($dir, 0700);
        $sidProcess = new Process(['C:/Windows/System32/whoami.exe', '/user', '/fo', 'csv', '/nh']);
        $sidProcess->mustRun();
        preg_match('/S-1-5-[0-9-]+/', $sidProcess->getOutput(), $sidMatch);
        (new Process(['C:/Windows/System32/icacls.exe', $dir, '/inheritance:r', '/grant:r', '*'.$sidMatch[0].':(OI)(CI)F', '*S-1-5-18:(OI)(CI)F']))->mustRun();
        $run = function (array $args, ?array $data = null, bool $success = true) use ($node, $root, $dir) {
            if (getenv('NEXORA_B4_INTEGRATED') === '6-B4') {
                require_once $root.'/scripts/lib/B4Supervision.php';
                \B4Supervision::assertRunning('local-test-step');
                (new Process([$node, 'scripts/lib/b4-stabilization-budget.mjs', $args[0]], $root))->mustRun();
            }
            $p = new Process([$node, ...$args], $root);
            if (getenv('NEXORA_B4_ATTEMPT') === '10') {
                require_once $root.'/scripts/lib/B4InfrastructureTime.php';
                $scope=\B4Attempt10::context();
                $stepMs=str_ends_with($args[0], 'lab-financial.mjs')?720000:(str_ends_with($args[0], 'lab-local-browser.mjs')?240000:150000);
                \B4InfrastructureTime::admit($scope,$stepMs+90000,'integral-step:'.basename($args[0]));
            }
            if ($data !== null) {
                $p->setInput(json_encode($data, JSON_THROW_ON_ERROR));
            }
            $p->setTimeout(str_ends_with($args[0], 'lab-financial.mjs') ? 720 : (str_ends_with($args[0], 'lab-local-browser.mjs') && in_array(getenv('NEXORA_B4_ATTEMPT'), ['7', '8', '9', '10'], true) ? 240 : 150))->run();
            if (! $success) {
                $this->assertFalse($p->isSuccessful());

                return [];
            }
            if (! $p->isSuccessful()) {
                file_put_contents($dir.'/step.failure.log', $p->getOutput().$p->getErrorOutput());
                throw new \RuntimeException('Runtime step failed:'.$args[0]);
            }

            return json_decode($p->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        };
        $nics = $run(['local-server/network.mjs', '--interfaces']);
        $loop = array_values(array_filter($nics, fn ($n) => $n['internal']))[0]['name'];
        $input = ['tenant' => $owner->tenant_id, 'branch' => $branch, 'mode' => 'isolated-test', 'identityExperiment' => true, 'commercialExperiment' => true, 'http' => 5218, 'backend' => 8038, 'control' => 5297, 'network' => ['version' => 1, 'interfaces' => [$loop], 'port' => 5468, 'discovery' => false], 'sql' => ['host' => '127.0.0.1', 'port' => 3322, 'database' => DB::getDatabaseName(), ...$identity], 'environment' => ['DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3322', 'DB_DATABASE' => DB::getDatabaseName(), 'DB_USERNAME' => $sql['username'], 'DB_PASSWORD' => $sql['password'], 'NEXORA_EVAL_RUN_TOKEN' => getenv('NEXORA_EVAL_RUN_TOKEN')]];
        file_put_contents($dir.'/install.private.json', json_encode($input));
        $install = $prepared ? $prepared['installation'] : $run(['local-server/install.mjs', $dir.'/install.private.json'])['installation'];
        if ($prepared) {
            $this->assertSame($prepared['profile_sha256'], hash_file('sha256', $install.'/profile.private.json'));
        }
        $profile = json_decode(file_get_contents($install.'/profile.private.json'), true);
        $supervisor = null;
        $cloud = null;
        $wait = function (callable $f, int $seconds = 120, bool $draining = false) use ($root) {
            $end = microtime(true) + $seconds;
            do {
                if (! $draining && getenv('NEXORA_B4_INTEGRATED') === '6-B4') {
                    require_once $root.'/scripts/lib/B4Supervision.php';
                    \B4Supervision::assertRunning('local-test-wait');
                }
                try {
                    if ($f()) {
                        return;
                    }
                } catch (\Throwable) {
                }usleep(250000);
            } while (microtime(true) < $end);
            $this->fail('Runtime/exchange readiness timeout');
        };
        $status = fn () => $run(['local-server/control.mjs', 'status', $install]);
        $start = function () use (&$supervisor, $node, $root, $install, $wait, $status) {
            $supervisor = new Process([$node, 'local-server/supervisor.mjs', $install], $root);
            $supervisor->setTimeout(null)->start();
            $wait(fn () => ($status()['state'] ?? '') === 'ready');
        };
        $stop = function () use ($install, $wait, &$supervisor, $dir) {
            $p = new Process(['C:/Program Files/nodejs/node.exe', 'local-server/control.mjs', 'stop', $install], realpath(base_path('..')));
            $p->setTimeout(20)->mustRun();
            $wait(fn () => ! file_exists($install.'/supervisor.lock'), 70, true);
            if ($supervisor) {
                $supervisor->wait();
                file_put_contents($dir.'/supervisor-'.time().'.log', $supervisor->getOutput().$supervisor->getErrorOutput());
            }
        };
        $command = function ($action, $data = [], $success = true) use ($run, $install, $owner) {
            $file = $install.'/b4-local-mfa.private.json';
            if (isset($data['current_password']) && ! isset($data['credential']) && is_file($file)) {
                $factor = json_decode(file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
                if (($factor['actor_id'] ?? $owner->id) !== $owner->id) {
                    return $run(['local-server/identity-control.mjs', $action, $install], ['actor_id' => $owner->id, 'data' => $data], $success);
                }
                if (! $factor['remaining_codes']) {
                    throw new \RuntimeException('No unused laboratory MFA factor');
                }
                $data['method'] = 'recovery';
                $data['credential'] = array_shift($factor['remaining_codes']);
                file_put_contents($file, json_encode($factor, JSON_THROW_ON_ERROR));
            }

            return $run(['local-server/identity-control.mjs', $action, $install], ['actor_id' => $owner->id, 'data' => $data], $success);
        };
        $write = function ($name, $value) use ($dir) {
            file_put_contents($dir.'/'.$name.'.pending', json_encode($value));
            rename($dir.'/'.$name.'.pending', $dir.'/'.$name.'.json');
        };
        $read = function ($name) use ($dir, $wait) {
            $wait(fn () => is_file($dir.'/'.$name.'.json'), 240);

            return json_decode(file_get_contents($dir.'/'.$name.'.json'), true);
        };
        $primaryError = null;
        try {
            $start();
            $this->assertTrue($status()['network']['ready']);
            if (getenv('NEXORA_B4_INTEGRATED') === '6-B4') {
                $run(['local-server/lab-export-tls.mjs', $install, $dir]);
                $write('transport', ['php' => $profile['php'], 'ini' => file_get_contents($install.'/php.ini'), 'ca' => $install.'/tls/ca.pem']);
            }
            $this->assertTrue($run(['local-server/commercial-probe.mjs', $install])['tls']);
            $command('anchor');
            $key = $command('commercial-initialize', ['current_password' => $pass]);
            $this->assertSame($profile['installation'], $key['installation_uuid']);
            $write('request', ['installation_uuid' => $key['installation_uuid'], 'receipt_public' => $key['receipt_public'], 'tenant_uuid' => $owner->tenant->public_id]);
            $cloud = new Process([PHP_BINARY, '-d', 'extension=sodium', 'scripts/evaluate-sql.php', '--filter=CloudCommercialExchangeTest', '--local-commercial'], $root, ['NEXORA_B4_EXCHANGE' => $dir, 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32))]);
            $cloud->setTimeout(null)->start();
            $a = $read('authorization');
            $operatorPin = $read('operator-root-pin');
            $enroll = ['current_password' => $pass, ...$a, 'expected_fingerprint' => $operatorPin['fingerprint']];
            $command('commercial-enroll', [...$enroll, 'expected_fingerprint' => str_repeat('0', 64)], false);
            $proof = $command('commercial-enroll', $enroll);
            $write('proof', $proof);
            $license1 = $read('license1');
            $operation = $license1['operation_uuid'];
            if (getenv('NEXORA_B4_INTEGRATED') !== '6-B4') {
                $command('commercial-receive', ['compact' => substr($license1['compact'], 0, -5).'AAAAA', 'operation_uuid' => $operation], false);
                $this->assertSame(0, DB::table('offline_commercial_bindings')->value('revision'));
                $command('commercial-receive-interrupted', ['compact' => $license1['compact'], 'operation_uuid' => $operation], false);
                $this->assertSame(1, DB::table('offline_commercial_bindings')->value('revision'));
            }
            $result = $command('commercial-receive', ['compact' => $license1['compact'], 'operation_uuid' => $operation]);
            $this->assertSame($result, $command('commercial-receive', ['compact' => $license1['compact'], 'operation_uuid' => $operation]));
            $active = $command('commercial-status');
            $this->assertSame('active', $active['status']);
            $this->assertFalse($active['financial_operations_enabled']);
            if (getenv('NEXORA_B4_INTEGRATED') === '6-B4') {
                $browser = $read('cloud-browser.private');
                $browser['role'] = 'cloud';
                $browser['installation_uuid'] = $profile['installation'];
                $write('browser-run.private', $browser);
                $this->assertTrue($run(['local-server/lab-browser.mjs', $dir.'/browser-run.private.json'])['real_cloud_panel']);
            }
            $snapshot = ['binding' => (array) DB::table('offline_commercial_bindings')->first(), 'receipt' => (array) DB::table('offline_commercial_receipts')->first()];
            file_put_contents($dir.'/commercial-sql-checkpoint.private.json', json_encode($snapshot));
            $pdo = DB::connection()->getPdo();
            $quote = fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value);
            $restore = ['DELETE FROM offline_commercial_receipts WHERE installation_uuid='.$quote($profile['installation']), 'DELETE FROM offline_commercial_bindings WHERE installation_uuid='.$quote($profile['installation'])];
            foreach (['offline_commercial_bindings' => 'binding', 'offline_commercial_receipts' => 'receipt'] as $table => $part) {
                $record = $snapshot[$part];
                $restore[] = 'INSERT INTO '.$table.' (`'.implode('`,`', array_keys($record)).'`) VALUES ('.implode(',', array_map($quote, array_values($record))).')';
            }
            file_put_contents($dir.'/commercial-sql-checkpoint.sql', implode(";\n", $restore).";\n");
            $checkpointDigest = hash_file('sha256', $dir.'/commercial-sql-checkpoint.sql');
            if (getenv('NEXORA_B4_INTEGRATED') !== '6-B4') {
                $pid = $status()['pid'];
                $boot = json_decode(file_get_contents($install.'/runtime-boot.private.json'), true);
                $stop();
                $start();
                $this->assertNotSame($pid, $status()['pid']);
                $this->assertSame($boot['boot'], json_decode(file_get_contents($install.'/runtime-boot.private.json'), true)['boot']);
                $this->assertSame($active['claims'], $command('commercial-status')['claims']);
            }
            $this->assertTrue($run(['local-server/identity-control.mjs', 'connectivity', $install], ['actor_id' => $owner->id])['framework_outbound_blocked']);
            $write('rotate', []);
            $renew = $read('license2');
            $command('commercial-keys', ['bundle' => substr($renew['keys']['bundle'], 0, -5).'AAAAA'], false);
            $command('commercial-keys', ['bundle' => $renew['keys']['bundle']]);
            $command('commercial-keys', ['bundle' => $a['public_set']['bundle']], false);
            $this->assertSame(2, $command('commercial-receive', ['compact' => $renew['manifest']['compact'], 'operation_uuid' => $renew['manifest']['operation_uuid']])['revision']);
            if (getenv('NEXORA_B4_INTEGRATED') === '6-B4') {
                $write('local-browser.private', ['root' => $install, 'owner_id' => $owner->id, 'user_id' => $operator->id, 'attempt' => (int) getenv('NEXORA_B4_ATTEMPT'), 'login' => ['email' => $operator->email, 'password' => $operatorPass]]);
                $this->assertTrue($run(['local-server/lab-local-browser.mjs', $dir.'/local-browser.private.json'])['real_local_panel']);
                $write('offline-request', []);
                $this->assertTrue($read('offline-confirmed')['https_listener_closed']);
                $this->assertTrue($run(['local-server/lab-local-browser.mjs', $dir.'/local-browser.private.json', '--offline'])['real_local_panel']);
                $financial = $run(['local-server/lab-financial.mjs', $install, (string) $owner->id]);
                $this->assertTrue($financial['passed']);
                $write('financial-public-result', $financial);
            }
            $write('revoke', []);
            $revoked = $read('revocation');
            $command('commercial-keys', ['bundle' => $revoked['keys']['bundle']]);
            $this->assertFalse($command('commercial-status')['can_start']);
            $revocationOperation = $revoked['manifest']['operation_uuid'];
            $ack = $command('commercial-receive', ['compact' => $revoked['manifest']['compact'], 'operation_uuid' => $revocationOperation]);
            $write('ack', $ack);
            $finished = $read('finished');
            $cloud->wait();
            file_put_contents($dir.'/cloud.log', $cloud->getOutput().$cloud->getErrorOutput());
            $this->assertTrue($cloud->isSuccessful());
            $env = json_decode(file_get_contents($install.'/environment.private.json'), true);
            $this->assertNotSame($finished['application_key_digest'], hash('sha256', $env['APP_KEY']));
            $this->assertNotSame($finished['database'], DB::getDatabaseName());
            $this->assertSame(0, DB::table('cloud_offline_keys')->count());
            $this->assertSame(0, DB::table('cloud_users')->count());
            try {
                DB::select('SELECT COUNT(*) FROM `'.$finished['database'].'`.cloud_offline_keys');
                $this->fail('Cross-schema custody access must be denied');
            } catch (QueryException $e) {
                $this->assertSame(1142, $e->errorInfo[1]);
            }
            // Restore only the synthetic commercial SQL checkpoint, keeping external journal.
            $this->assertSame($checkpointDigest, hash_file('sha256', $dir.'/commercial-sql-checkpoint.sql'));
            DB::transaction(function () use ($dir) {
                foreach (explode(";\n", trim(file_get_contents($dir.'/commercial-sql-checkpoint.sql'))) as $statement) {
                    if (trim($statement) !== '') {
                        DB::unprepared(rtrim($statement, ';'));
                    }
                }
            });
            $this->assertFalse($command('commercial-status')['can_start']);
            $moved = [];
            try {
                foreach (glob($install.'/commercial/journal/*.jws') as $entry) {
                    if (preg_match('/\A[23]-/', basename($entry))) {
                        rename($entry, $entry.'.evidence-held');
                        $moved[] = $entry;
                    }
                }
                $this->assertFalse($command('commercial-status')['can_start'], 'Sealed receipt floor must also reject old SQL with missing recent journal files.');
                $command('commercial-receive', ['compact' => $license1['compact'], 'operation_uuid' => (string) Str::uuid()], false);
            } finally {
                foreach ($moved as $entry) {
                    rename($entry.'.evidence-held', $entry);
                }
            }
            $command('commercial-receive', ['compact' => $license1['compact'], 'operation_uuid' => (string) Str::uuid()], false);
            $command('commercial-receive', ['compact' => $revoked['manifest']['compact'], 'operation_uuid' => $revocationOperation]);
            $this->assertSame('revoked', $command('commercial-status')['status']);
            $journal = glob($install.'/commercial/journal/3-*.jws')[0];
            rename($journal, $journal.'.evidence-held');
            $this->assertFalse($command('commercial-status')['can_start']);
            rename($journal.'.evidence-held', $journal);
            rename($install.'/commercial/identity.dpapi', $install.'/commercial/identity.dpapi.evidence-held');
            $this->assertFalse($command('commercial-status')['can_start']);
            $command('commercial-initialize', ['current_password' => $pass], false);
            rename($install.'/commercial/identity.dpapi.evidence-held', $install.'/commercial/identity.dpapi');
            $recovery = $command('commercial-recovery-confirm', ['current_password' => $pass, 'expected_fingerprint' => $operatorPin['fingerprint']]);
            $this->assertTrue($recovery['recovery_verified']);
            $this->assertSame('revoked', $recovery['status']);
            if (getenv('NEXORA_B4_INTEGRATED') === '6-B4') {
                $sealedHash = hash_file('sha256', $install.'/commercial/identity.dpapi');
                $stop();
                $start();
                $this->assertSame($sealedHash, hash_file('sha256', $install.'/commercial/identity.dpapi'));
                $this->assertSame(3, $command('commercial-status')['revision']);
            }
            $this->assertSame('revoked', $command('commercial-status')['status']);
            $this->assertSame(getenv('NEXORA_B4_INTEGRATED') === '6-B4' ? 1 : 0, DB::table('sales')->count());
            $this->assertSame(getenv('NEXORA_B4_INTEGRATED') === '6-B4' ? 3 : 0, DB::table('payments')->count());
        } catch (\Throwable $error) {
            $primaryError = $error;
            throw $error;
        } finally {
            MonotonicProcessDrain::cleanup($primaryError, [
                'local' => function () use ($install, $stop) {
                    if (file_exists($install.'/supervisor.lock')) {
                        $stop();
                    }
                },
                'cloud' => function () use (&$cloud, $write, $dir) {
                    if ($cloud && $cloud->isRunning()) {
                        $write('abort', []);
                        $cloud->setTimeout(null)->wait();
                        file_put_contents($dir.'/cloud-cancelled.log', $cloud->getOutput().$cloud->getErrorOutput());
                    }
                },
            ], function ($name, \Throwable $error) use ($dir) {
                file_put_contents($dir.'/cleanup-secondary.private.jsonl', json_encode(['component' => $name, 'type' => get_class($error), 'message' => $error->getMessage()], JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
            });
        }
    }
}
