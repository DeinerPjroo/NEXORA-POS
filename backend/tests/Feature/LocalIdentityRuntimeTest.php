<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class LocalIdentityRuntimeTest extends TestCase
{
    public function test_confirmed_provisioning_tls_and_restart_without_cloud_keep_authority_scoped(): void
    {
        $this->assertSame('3322', (string) config('database.connections.mysql.port'));
        PermissionCatalog::seed();
        $pass = bin2hex(random_bytes(20));
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO runtime B3', 'business_type' => 'restaurant', 'branch_name' => 'Local', 'name' => 'Owner', 'email' => 'b3-runtime-owner@example.test', 'password' => $pass]);
        $employees = [];
        $employeeRole = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $role = Role::create(['name' => 'SIMULADO runtime mesero']);
            $role->permissions()->syncWithPivotValues($owner->role->permissions->where('key', 'orders.view')->pluck('id')->all(), ['tenant_id' => $owner->tenant_id]);

            return $role;
        });
        for ($i = 0; $i < 2; $i++) {
            $u = new User(['name' => 'Empleado '.$i, 'email' => 'b3-runtime-'.$i.'@example.test', 'password' => $pass]);
            $u->forceFill(['tenant_id' => $owner->tenant_id, 'role_id' => $employeeRole->id, 'is_active' => true, 'all_branches' => true])->save();
            $employees[] = $u->refresh();
        }
        $branch = (int) DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $sql = config('database.connections.mysql');
        $adminConfig = json_decode(file_get_contents(base_path('../.runtime/sql-eval6a2-11.4.14-3322/admin.private.json')), true);
        $admin = new \PDO('mysql:host=127.0.0.1;port=3322;dbname=mysql', $adminConfig['username'], $adminConfig['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        \NexoraEvaluationDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3322], $admin->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(\PDO::FETCH_ASSOC), true);
        $account = $admin->quote($sql['username'])."@'127.0.0.1'";
        $db = DB::getDatabaseName();
        $admin->exec('REVOKE ALL PRIVILEGES ON `'.$db.'`.* FROM '.$account);
        $admin->exec('GRANT SELECT,INSERT,UPDATE,DELETE ON `'.$db.'`.* TO '.$account);
        $admin = null;
        $root = realpath(base_path('..'));
        $node = 'C:/Program Files/nodejs/node.exe';
        $private = $root.'/.runtime/b3-runtime-'.bin2hex(random_bytes(8)).'.private.json';
        $run = function (array $args, int $timeout = 180) use ($root, $node, $private) {
            $p = new Process([$node, ...$args], $root);
            $p->setTimeout($timeout)->run();
            if (! $p->isSuccessful()) {
                file_put_contents($private.'.failure.log', $p->getOutput().$p->getErrorOutput());
                throw new \RuntimeException('Isolated runtime step failed; private evidence retained');
            }

            return $p->getOutput();
        };
        $nics = json_decode($run(['local-server/network.mjs', '--interfaces']), true);
        $loop = array_values(array_filter($nics, fn ($n) => $n['internal']))[0]['name'];
        $identity = (array) DB::selectOne('SELECT @@datadir datadir,@@version version,@@innodb_force_recovery recovery');
        $input = ['tenant' => $owner->tenant_id, 'branch' => $branch, 'mode' => 'isolated-test', 'identityExperiment' => true, 'http' => 5208, 'backend' => 8028, 'control' => 5298, 'network' => ['version' => 1, 'interfaces' => [$loop], 'port' => 5448, 'discovery' => false], 'sql' => ['host' => '127.0.0.1', 'port' => 3322, 'database' => $db, ...$identity], 'environment' => ['DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3322', 'DB_DATABASE' => $db, 'DB_USERNAME' => $sql['username'], 'DB_PASSWORD' => $sql['password'], 'NEXORA_EVAL_RUN_TOKEN' => getenv('NEXORA_EVAL_RUN_TOKEN')]];
        file_put_contents($private, json_encode($input));
        $install = json_decode($run(['local-server/install.mjs', $private]), true)['installation'];
        $profile = json_decode(file_get_contents($install.'/profile.private.json'), true);
        $supervisor = new Process([$node, 'local-server/supervisor.mjs', $install], $root);
        $supervisor->setTimeout(null)->start();
        $wait = function (callable $fn, int $seconds = 90) {
            $until = microtime(true) + $seconds;
            do {
                try {
                    if ($fn()) {
                        return;
                    }
                } catch (\Throwable) {
                }usleep(300000);
            } while (microtime(true) < $until);
            $this->fail('Isolated runtime readiness timeout');
        };
        $status = fn () => json_decode($run(['local-server/control.mjs', 'status', $install], 15), true);
        $stop = function () use ($run, $install, $wait) {
            $run(['local-server/control.mjs', 'stop', $install], 15);
            $wait(fn () => ! file_exists($install.'/supervisor.lock'), 60);
        };
        $client = $private.'.client.json';
        file_put_contents($client, json_encode(['root' => $install, 'owner_id' => $owner->id, 'owner_login' => ['email' => $owner->email, 'password' => $pass], 'login' => ['email' => $employees[0]->email, 'password' => $pass], 'employee_id' => $employees[0]->id, 'revoked_login' => ['email' => $employees[1]->email, 'password' => $pass], 'revoked_id' => $employees[1]->id]));
        try {
            $wait(fn () => ($status()['state'] ?? '') === 'ready');
            $this->assertTrue($status()['network']['ready']);
            $result = json_decode($run(['local-server/identity-client.mjs', $client]), true);
            $this->assertTrue($result['confirmed']);
            $this->assertTrue($result['tls']);
            $this->assertTrue($result['wss']);
            $this->assertTrue($result['revoked']);
            $boot = json_decode(file_get_contents($install.'/runtime-boot.private.json'), true);
            $oldPid = $status()['pid'];
            $duplicate = new Process([$node, 'local-server/supervisor.mjs', $install], $root);
            $duplicate->setTimeout(30)->run();
            $this->assertNotSame(0, $duplicate->getExitCode());
            $this->assertSame($boot, json_decode(file_get_contents($install.'/runtime-boot.private.json'), true));
        } finally {
            if ($supervisor->isRunning()) {
                $stop();
                $supervisor->wait();
            }file_put_contents($install.'/b3-first-runtime.private.log', $supervisor->getOutput().$supervisor->getErrorOutput());
        }
        $this->assertSame(0, $supervisor->getExitCode());
        $launcher = new Process(['C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe', '-NoProfile', '-File', $root.'/local-server/start.ps1', '-Installation', $profile['installation']], $root);
        $launcher->setTimeout(100)->run();
        if (! $launcher->isSuccessful()) {
            throw new \RuntimeException('Isolated restart failed; private runtime logs retained');
        }
        try {
            $wait(fn () => ($status()['state'] ?? '') === 'ready');
            $newBoot = json_decode(file_get_contents($install.'/runtime-boot.private.json'), true);
            $this->assertSame($boot['boot'], $newBoot['boot']);
            $this->assertNotSame($oldPid, $status()['pid']);
            $resume = json_decode($run(['local-server/identity-client.mjs', $client, '--resume']), true);
            $this->assertTrue($resume['persisted']);
            $this->assertTrue($resume['revokedStillDenied']);
            $this->assertTrue($resume['loginAfterRestart']);
            $this->assertSame(3, DB::table('local_identity_grants')->count());
            $this->assertSame(0, DB::table('sales')->count());
            $this->assertSame(0, DB::table('payments')->count());
            $this->assertSame(0, DB::table('cloud_users')->count());
        } finally {
            $stop();
        }
        $env = json_decode(file_get_contents($install.'/environment.private.json'), true);
        $env['NEXORA_LOCAL_TENANT'] = '9999';
        file_put_contents($install.'/environment.private.json', json_encode($env));
        $altered = new Process([$node, 'local-server/supervisor.mjs', $install], $root);
        $altered->setTimeout(30)->run();
        $this->assertNotSame(0, $altered->getExitCode());
        $this->assertFileDoesNotExist($install.'/supervisor.lock');
    }
}
