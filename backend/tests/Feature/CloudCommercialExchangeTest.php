<?php

namespace Tests\Feature;

use App\Domains\Cloud\CloudOfflineReadModel;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\B4FilterEvidence;
use Tests\Support\CloudLoginDiagnostic;
use Tests\Support\CloudOfflineFixture;
use Tests\Support\MonotonicProcessDrain;
use Tests\TestCase;

// Separate process, schema, credentials and APP_KEY. Exchanges public material only.
final class CloudCommercialExchangeTest extends TestCase
{
    use CloudLoginDiagnostic;
    use CloudOfflineFixture;

    private ?\Closure $httpStop = null;

    public function test_cloud_side_of_separated_runtime_exchange(): void
    {
        if (getenv('NEXORA_B4_DIAGNOSTIC')) {
            $this->runCloudLoginDiagnostic();

            return;
        }
        $dir = realpath((string) getenv('NEXORA_B4_EXCHANGE'));
        if (! $dir || ! preg_match('/b4-exchange-[a-f0-9]{16}$/', $dir)) {
            $this->markTestSkipped('Private orchestrated exchange only.');
        }
        $request = json_decode(file_get_contents($dir.'/request.json'), true);
        [$owner,$actor,$r,$admin,$codes,$branch] = $this->cloudFixture(false, getenv('NEXORA_B4_INTEGRATED') === '6-B4' ? 600 : null);
        $primaryError = null;
        try {
            if (getenv('NEXORA_B4_INTEGRATED') === '6-B4') {
                $this->startLaboratoryHttp($dir, $owner, $actor, $codes);
            }
            Tenant::whereKey($owner->tenant_id)->update(['public_id' => $request['tenant_uuid']]);
            $owner->unsetRelation('tenant');
            $admin->execute($r, 'key.bootstrap', null, $this->command(['revision' => 0, 'target_kid' => null, ...$this->factor($codes[0])]));
            $i = $admin->execute($r, 'installation.register', $owner->tenant_id, $this->command(['installation_uuid' => $request['installation_uuid'], 'branch_id' => $branch, 'branch_uuid' => (string) Str::uuid(), 'receipt_public' => $request['receipt_public']]));
            $a = $admin->execute($r, 'enrollment.prepare', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, ...$this->factor($codes[1])]));
            $this->write($dir, 'authorization', $a);
            $this->write($dir, 'operator-root-pin', ['fingerprint' => $admin->inspect($r)['root_fingerprint']]);
            $proof = $this->read($dir, 'proof');
            $admin->execute($r, 'enrollment.confirm', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'enrollment_uuid' => $proof['enrollment_uuid'], 'proof' => $proof['proof']]));
            $admin->execute($r, 'policy.configure', $owner->tenant_id, $this->command(['revision' => 0, 'window_seconds' => 86400, 'device_limit' => 2]));
            $budgets = $this->budgets(2);
            if (in_array(getenv('NEXORA_B4_ATTEMPT'), ['7', '8', '9', '10'], true)) {
                $budgets['device'] = 2;
            }
            $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $budgets]));
            $issued = $admin->execute($r, 'manifest.issue', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 2, 'commercial_revision' => 1]));
            if (getenv('NEXORA_B4_INTEGRATED') === '6-B4') {
                $this->verifyGlobalFilters($admin, $r, $owner, $branch, $i);
            }
            $this->write($dir, 'license1', $admin->manifest($r, $owner->tenant_id, $i['installation_uuid'], 1));
            $this->read($dir, 'rotate');
            $admin->execute($r, 'key.rotate', null, $this->command(['revision' => 1, 'target_kid' => null, ...$this->factor($codes[2])]));
            $admin->execute($r, 'manifest.issue', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 3, 'commercial_revision' => 1]));
            $this->write($dir, 'license2', ['keys' => $admin->inspect($r), 'manifest' => $admin->manifest($r, $owner->tenant_id, $i['installation_uuid'], 2)]);
            $this->read($dir, 'revoke');
            if (in_array(getenv('NEXORA_B4_ATTEMPT'), ['7', '8', '9', '10'], true)) {
                // Ordinary commercial revocation can release capacity after
                // acknowledgement/deadline. Compromised-key security_hold is
                // separately covered and must never be cleared for this test.
                $admin->execute($r, 'key.rotate', null, $this->command(['revision' => 2, 'target_kid' => null, ...$this->factor($codes[3])]));
            } else {
                $vault = DB::table('cloud_offline_vault')->first();
                $admin->execute($r, 'key.revoke', null, $this->command(['revision' => 2, 'target_kid' => $vault->active_kid, ...$this->factor($codes[3])]));
            }
            $admin->execute($r, 'manifest.revoke', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 4]));
            $this->write($dir, 'revocation', ['keys' => $admin->inspect($r), 'manifest' => $admin->manifest($r, $owner->tenant_id, $i['installation_uuid'], 3)]);
            $ack = $this->read($dir, 'ack');
            $result = $admin->execute($r, 'revocation.receive', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 5, 'receipt' => $ack['receipt']]));
            $this->assertFalse($result['capacity_released']);
            $this->assertSame(2, $admin->inspect($r, $owner->tenant_id)['held_budgets']['employee']);
            if (getenv('NEXORA_B4_INTEGRATED') === '6-B4') {
                $released = $admin->execute($r, 'allocation.release', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 6, ...$this->factor($codes[4])]));
                $this->assertSame(0, $admin->inspect($r, $owner->tenant_id)['held_budgets']['employee']);
            }
            $this->assertSame(0, DB::table('sales')->count());
            $this->assertSame(0, DB::table('payments')->count());
            $this->write($dir, 'finished', ['confirmed' => true, 'database' => DB::getDatabaseName(), 'application_key_digest' => hash('sha256', config('app.key')), 'sales' => 0, 'payments' => 0]);
        } catch (\Throwable $error) {
            $primaryError = $error;
            throw $error;
        } finally {
            if ($this->httpStop) {
                MonotonicProcessDrain::preserving($primaryError, $this->httpStop, function (\Throwable $error) use ($dir) {
                    file_put_contents($dir.'/cloud-drain.failure.json', json_encode(['type' => get_class($error), 'message' => $error->getMessage(), 'primary_preserved' => true], JSON_THROW_ON_ERROR));
                });
            }
        }
    }

    private function write(string $dir, string $name, array $data): void
    {
        file_put_contents($dir.'/'.$name.'.pending', json_encode($data, JSON_THROW_ON_ERROR));
        rename($dir.'/'.$name.'.pending', $dir.'/'.$name.'.json');
    }

    private function verifyGlobalFilters($admin, $r, $owner, int $branch, array $installation): void
    {
        $tenant = $owner->tenant_id;
        $row = DB::table('cloud_offline_installations')->where('installation_uuid', $installation['installation_uuid'])->first();
        // Registered through the real administration service; no budgets or extra
        // physical runtimes. Ordered identifiers put the real runtime past100.
        for ($n = 1; $n <= 102; $n++) {
            $admin->execute($r, 'installation.register', $tenant, $this->command([
                'installation_uuid' => sprintf('00000000-0000-4000-8000-%012d', $n),
                'branch_id' => $branch, 'branch_uuid' => $row->branch_uuid,
                'receipt_public' => $row->receipt_public,
            ]));
        }
        if (getenv('NEXORA_B4_REUSE_APPROVED_FILTERS') === '1') {
            if (in_array(getenv('NEXORA_B4_ATTEMPT'), ['6', '7', '8', '9', '10'], true)) {
                B4FilterEvidence::verify(realpath(base_path('..')), json_decode(file_get_contents(base_path('../.runtime/b4-final-20261226/derived-filter-evidence-attempt6.json')), true, 32, JSON_THROW_ON_ERROR));

                return;
            }
            $evidence = json_decode(file_get_contents(base_path('../.runtime/b4-final-20261226/approved-filter-evidence.json')), true, 32, JSON_THROW_ON_ERROR);
            if (($evidence['assertions'] ?? 0) !== 14) {
                throw new \RuntimeException('Missing approved filter evidence');
            }
            foreach ($evidence['source_sha256'] as $path => $digest) {
                if (! hash_equals($digest, hash_file('sha256', base_path('../'.$path)))) {
                    throw new \RuntimeException('Filter source changed; directed regression required');
                }
            }

            return;
        }
        $first = $admin->inspect($r, $tenant);
        $this->assertSame(103, $first['installations_total']);
        $this->assertCount(100, $first['installations']);
        $this->assertNotContains($row->installation_uuid, array_column($first['installations'], 'installation_uuid'));
        $filtered = clone $r;
        $filtered->query->replace(['page' => 1, 'branch_id' => $branch, 'modality' => 'local_cloud', 'commercial_state' => 'active', 'installation_state' => 'active']);
        $found = $admin->inspect($filtered, $tenant);
        $this->assertSame(1, $found['installations_total']);
        $this->assertSame($row->installation_uuid, $found['installations'][0]['installation_uuid']);
        $filtered->query->replace(['page' => 2]);
        $this->assertCount(3, $admin->inspect($filtered, $tenant)['installations']);
        $filtered->query->replace(['branch_id' => 2147483647]);
        $this->assertSame(0, $admin->inspect($filtered, $tenant)['installations_total']);
        $filtered->query->replace(['commercial_state' => "active' OR 1=1"]);
        try {
            $admin->inspect($filtered, $tenant);
            $this->fail('Invalid filter accepted');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $signed = DB::table('cloud_offline_issuances')->first();
        DB::table('cloud_offline_issuances')->where('id', $signed->id)->update(['deployment' => null, 'contract_starts_at' => null, 'contract_expires_at' => null]);
        CloudOfflineReadModel::backfill();
        $restored = DB::table('cloud_offline_issuances')->where('id', $signed->id)->first();
        $this->assertSame($signed->compact, $restored->compact);
        $this->assertSame($signed->digest, $restored->digest);
        $this->assertSame($signed->revision, $restored->revision);
        $this->assertSame('local_cloud', $restored->deployment);
        $this->assertSame(1, CloudOfflineReadModel::page($tenant, ['modality' => 'local_cloud'])['installations_total']);
        $this->assertSame(0, CloudOfflineReadModel::page(2147483647, [])['installations_total']);
    }

    private function startLaboratoryHttp(string $dir, $owner, $actor, array $codes): void
    {
        $t = $this->read($dir, 'transport');
        $storage = $dir.'/cloud-storage';
        foreach (['logs', 'framework/sessions', 'framework/cache/data', 'framework/views', 'bootstrap'] as $part) {
            if (! is_dir($storage.'/'.$part)) {
                mkdir($storage.'/'.$part, 0700, true);
            }
        }
        $sql = config('database.connections.mysql');
        // Laravel's cache path normalizer does not recognize a Windows drive
        // prefix here. Keep the cache relative to the read-only backend code,
        // resolving into this fixture's private storage rather than backend/C:.
        $cache = '../.runtime/'.basename($dir).'/cloud-storage/bootstrap';
        $origin = 'https://127.0.0.1:5470';
        $environment = [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => config('app.key'),
            'APP_URL' => $origin, 'FRONTEND_URL' => $origin, 'SANCTUM_STATEFUL_DOMAINS' => '127.0.0.1:5470',
            'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3322',
            'DB_DATABASE' => DB::getDatabaseName(), 'DB_USERNAME' => $sql['username'], 'DB_PASSWORD' => $sql['password'],
            'NEXORA_EVAL_RUN_TOKEN' => getenv('NEXORA_EVAL_RUN_TOKEN'),
            'NEXORA_SQL_EVALUATION' => '6-A2', 'NEXORA_ISOLATED_DATABASE' => DB::getDatabaseName(),
            'NEXORA_COMMERCIAL_LOCAL_SANDBOX' => '6-B4', 'NEXORA_OFFLINE_CUSTODY_PROVIDER' => 'experimental_encrypted_db',
            'SESSION_DRIVER' => 'database', 'SESSION_SECURE_COOKIE' => 'true', 'CACHE_STORE' => 'database',
            'MAIL_MAILER' => 'array', 'BROADCAST_CONNECTION' => 'null', 'QUEUE_CONNECTION' => 'database',
            'APP_CONFIG_CACHE' => $cache.'/config.php', 'APP_SERVICES_CACHE' => $cache.'/services.php',
            'APP_PACKAGES_CACHE' => $cache.'/packages.php', 'NEXORA_BLOCK_EXTERNAL_HTTP' => '1',
        ];
        $ini = $dir.'/cloud.private.ini';
        file_put_contents($ini, preg_replace('/^error_log=.*$/m', 'error_log="'.$storage.'/logs/php.private.log"', $t['ini']));
        $config = ['role' => 'b4-cloud-exchange', 'port' => 5470, 'host' => '127.0.0.1:5470',
            'backend' => base_path(), 'storage' => $storage, 'site' => realpath(base_path('../frontend/dist')),
            'php' => $t['php'], 'ini' => $ini, 'environment' => $environment,
            'tls' => json_decode(file_get_contents($dir.'/cloud-tls.private.json'), true),
        ];
        foreach (['NEXORA_B4_ATTEMPT', 'NEXORA_B4_INTEGRATED', 'NEXORA_B4_SUPERVISION_FILE', 'NEXORA_B4_SUPERVISION_ID', 'NEXORA_B4_SUPERVISION_SHA256'] as $key) {
            $config['environment'][$key] = getenv($key);
        }
        $file = $dir.'/cloud-http.private.json';
        file_put_contents($file, json_encode($config, JSON_THROW_ON_ERROR));
        $server = new Process(['C:/Program Files/nodejs/node.exe', 'local-server/lab-cloud-server.mjs', $file], realpath(base_path('..')));
        $input = new InputStream;
        $server->setInput($input)->setTimeout(null)->start();
        $this->httpStop = function () use ($server, $input, $dir) {
            $this->httpStop = null;
            $closed = MonotonicProcessDrain::stop($server, $input, $dir.'/cloud-http.private.json.closed.json');
            file_put_contents($dir.'/cloud-http.private.log', $server->getOutput().$server->getErrorOutput());
            $this->assertTrue($server->isSuccessful(), 'Cloud HTTP orderly drain');
            $this->assertTrue($closed['orderly'] && $closed['workers'] === 0);
        };
        $end = microtime(true) + 20;
        while (! str_contains($server->getOutput(), 'ready')) {
            if (! $server->isRunning() || microtime(true) >= $end) {
                throw new \RuntimeException('Cloud HTTPS not ready');
            }
            usleep(100000);
        }
        $this->write($dir, 'cloud-browser.private', ['origin' => $origin, 'company' => $owner->tenant_id, 'email' => $actor->email,
            'password' => 'Synthetic-Cloud-923!', 'mfa_code' => $codes[6], 'ca' => $t['ca']]);
    }

    private function read(string $dir, string $name): array
    {
        $end = microtime(true) + (getenv('NEXORA_B4_INTEGRATED') === '6-B4' ? 1200 : 240);
        while (! is_file($dir.'/'.$name.'.json')) {
            if (getenv('NEXORA_B4_INTEGRATED') === '6-B4') {
                require_once base_path('../scripts/lib/B4Supervision.php');
                \B4Supervision::assertRunning('cloud-test-wait');
            }
            if ($this->httpStop && is_file($dir.'/offline-request.json')) {
                ($this->httpStop)();
                $this->write($dir, 'offline-confirmed', ['https_listener_closed' => true]);
            }
            if (is_file($dir.'/abort.json')) {
                throw new \RuntimeException('Orchestrator cancelled public exchange');
            }if (microtime(true) > $end) {
                throw new \RuntimeException('Public exchange timed out:'.$name);
            }usleep(100000);
        }

        return json_decode(file_get_contents($dir.'/'.$name.'.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
