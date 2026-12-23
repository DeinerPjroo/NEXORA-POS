<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Jobs\LocalServerHealthProbe;
use App\Models\Branch;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class LocalServerNetworkTest extends TestCase
{
    public function test_local_network_tls_pairing_scopes_revocation_and_restart(): void
    {
        $this->assertSame('3322', (string) config('database.connections.mysql.port'));
        $this->assertMatchesRegularExpression('/\Anexora_test_[a-f0-9]{16}\z/', DB::getDatabaseName());
        PermissionCatalog::seed();
        $password = bin2hex(random_bytes(20));
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO 6-B2', 'business_type' => 'restaurant', 'branch_name' => 'Laboratorio', 'name' => 'Operador de prueba', 'email' => 'local-b1@example.test', 'password' => $password]);
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $peer = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO otra empresa', 'business_type' => 'restaurant', 'branch_name' => 'Otra sede', 'name' => 'Otro propietario', 'email' => 'foreign-b2@example.test', 'password' => $password]);
        app(TenantContext::class)->run($owner->tenant_id, fn () => Branch::create(['name' => 'Otra sucursal misma empresa', 'code' => 'OTRA']));
        $sql = config('database.connections.mysql');
        // Migration account becomes the restricted service account only after provisioning.
        // Admin remains separate; this is solely the freshly registered fixture on3322.
        $adminConfig = json_decode(file_get_contents(base_path('../.runtime/sql-eval6a2-11.4.14-3322/admin.private.json')), true);
        $admin = new \PDO('mysql:host=127.0.0.1;port=3322;dbname=mysql', $adminConfig['username'], $adminConfig['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        \NexoraEvaluationDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3322], $admin->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(\PDO::FETCH_ASSOC), true);
        $account = $admin->quote($sql['username'])."@'127.0.0.1'";
        $database = DB::getDatabaseName();
        $admin->exec('REVOKE ALL PRIVILEGES ON `'.$database.'`.* FROM '.$account);
        $admin->exec('GRANT SELECT,INSERT,UPDATE,DELETE ON `'.$database.'`.* TO '.$account);
        $restricted = new \PDO('mysql:host=127.0.0.1;port=3322;dbname='.$database, $sql['username'], $sql['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        try {
            $restricted->exec('CREATE TEMPORARY TABLE local_server_forbidden (id INT)');
            $this->fail('Service account unexpectedly accepted DDL');
        } catch (\PDOException $error) {
            $this->assertContains($error->errorInfo[1], [1044, 1142]);
        }
        $restricted = null;
        $admin = null;
        $root = realpath(base_path('..'));
        $private = $root.'/.runtime/local-server-input-'.bin2hex(random_bytes(8)).'.private.json';
        $identity = (array) DB::selectOne('SELECT @@datadir datadir,@@version version,@@innodb_force_recovery recovery');
        $input = ['tenant' => $owner->tenant_id, 'branch' => $branch, 'mode' => 'isolated-test', 'http' => 5206, 'backend' => 8026, 'control' => 5296, 'network' => ['version' => 1, 'interfaces' => ['Loopback Pseudo-Interface 1'], 'port' => 5446, 'discovery' => false],
            'sql' => ['host' => '127.0.0.1', 'port' => 3322, 'database' => DB::getDatabaseName(), ...$identity],
            'environment' => ['DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3322', 'DB_DATABASE' => DB::getDatabaseName(), 'DB_USERNAME' => $sql['username'], 'DB_PASSWORD' => $sql['password'], 'NEXORA_EVAL_RUN_TOKEN' => getenv('NEXORA_EVAL_RUN_TOKEN')]];
        $list = new Process(['C:/Program Files/nodejs/node.exe', 'local-server/network.mjs', '--interfaces'], $root);
        $list->mustRun();
        $nics = json_decode($list->getOutput(), true);
        $input['network']['interfaces'] = [array_values(array_filter($nics, fn ($i) => $i['internal']))[0]['name']];
        file_put_contents($private, json_encode($input, JSON_THROW_ON_ERROR));
        $node = 'C:/Program Files/nodejs/node.exe';
        $run = function (array $args, int $timeout = 120) use ($node, $root): string {
            $p = new Process([$node, ...$args], $root);
            $p->setTimeout($timeout)->mustRun();

            return $p->getOutput();
        };
        $install = json_decode($run(['local-server/install.mjs', $private]), true, 512, JSON_THROW_ON_ERROR)['installation'];
        $profile = json_decode(file_get_contents($install.'/profile.private.json'), true);
        $token = file_get_contents($install.'/control-token.private');
        $supervisor = new Process([$node, 'local-server/supervisor.mjs', $install], $root);
        $supervisor->setTimeout(null)->start();
        $status = fn () => json_decode($run(['local-server/control.mjs', 'status', $install], 10), true);
        $wait = function (callable $condition, int $seconds = 70): void {
            $until = microtime(true) + $seconds;
            do {
                try {
                    if ($condition()) {
                        return;
                    }
                } catch (\Throwable) {
                }
                usleep(300000);
            } while (microtime(true) < $until);
            $this->fail('Timed out waiting for private local runtime');
        };
        try {
            $wait(fn () => ($status()['state'] ?? '') === 'ready');
            $client = $private.'.client.json';
            file_put_contents($client, json_encode(['http' => 5206, 'tenant' => $owner->tenant_id, 'branch' => $branch, 'root' => $install, 'peerLogin' => ['email' => $peer->email, 'password' => $password], 'sqlPassword' => $sql['password'], 'login' => ['email' => $owner->email, 'password' => $password]]));
            $clientResult = json_decode($run(['local-server/network-client.mjs', $client]), true);
            $this->assertTrue($clientResult['normalLogin']);
            $this->assertTrue($clientResult['csrfEnforced']);
            $this->assertSame('ready', $status()['state']);
            $worker = $status()['worker'];
            $run(['-e', 'process.kill(Number(process.argv[1]))', (string) $worker]);
            $wait(fn () => ($status()['state'] ?? '') === 'ready' && $status()['worker'] !== $worker);
            $runtimeEnv = json_decode(file_get_contents($install.'/environment.private.json'), true);
            $nonce = bin2hex(random_bytes(16));
            app('queue')->connection('database')->pushOn($runtimeEnv['DB_QUEUE'], new LocalServerHealthProbe($profile['installation'], $nonce));
            $wait(fn () => DB::table('cache')->where('key', $runtimeEnv['CACHE_PREFIX'].'local-server-health-'.$nonce)->exists());
            $this->assertSame(0, DB::table('failed_jobs')->count());
            $this->assertSame(0, DB::table('sales')->count());
            // Refuse another supervisor on the same lease/ports, without stopping the first.
            $duplicate = new Process([$node, 'local-server/supervisor.mjs', $install], $root);
            $duplicate->setTimeout(30)->run();
            $this->assertNotSame(0, $duplicate->getExitCode());
            $this->assertSame('ready', $status()['state']);
            file_put_contents($install.'/integration-result.private.json', json_encode(['client' => $clientResult, 'worker_receipt' => true, 'sales' => 0, 'duplicate_refused' => true]));
        } finally {
            if ($supervisor->isRunning()) {
                try {
                    $run(['local-server/control.mjs', 'stop', $install]);
                } catch (\Throwable) {
                }
                $wait(fn () => ! file_exists($install.'/supervisor.lock'), 50);
                $supervisor->wait();
            }
            file_put_contents($install.'/supervisor-output.private.log', $supervisor->getOutput().$supervisor->getErrorOutput());
        }
        $this->assertSame(0, $supervisor->getExitCode());
        $this->assertSame(0, DB::table('sales')->count());
        $this->assertSame(3, DB::table('branches')->count());
        // Reuse the installed package and datadir after a full supervisor stop.
        $launcher = new Process(['C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe', '-NoProfile', '-File', $root.'/local-server/start.ps1', '-Installation', $profile['installation']], $root);
        $launcher->setTimeout(90)->mustRun();
        try {
            $wait(fn () => ($status()['state'] ?? '') === 'ready');
            $this->assertSame(2, DB::table('users')->count());
            $resumed = json_decode($run(['local-server/network-client.mjs', $client, '--resume']), true);
            $this->assertTrue($resumed['reconnected']);
        } finally {
            $run(['local-server/control.mjs', 'stop', $install]);
            $wait(fn () => ! file_exists($install.'/supervisor.lock'), 50);
        }
        $this->assertSame(3, DB::table('branches')->count());
        $environment = json_decode(file_get_contents($install.'/environment.private.json'), true);
        $environment['DB_PORT'] = '3323';
        file_put_contents($install.'/environment.private.json', json_encode($environment));
        $rejected = new Process([$node, 'local-server/supervisor.mjs', $install], $root);
        $rejected->setTimeout(30)->run();
        $this->assertNotSame(0, $rejected->getExitCode());
        $this->assertFileDoesNotExist($install.'/supervisor.lock');
    }
}
