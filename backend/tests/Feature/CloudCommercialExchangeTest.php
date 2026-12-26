<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CloudOfflineFixture;
use Tests\TestCase;

// Separate process, schema, credentials and APP_KEY. Exchanges public material only.
final class CloudCommercialExchangeTest extends TestCase
{
    use CloudOfflineFixture;

    public function test_cloud_side_of_separated_runtime_exchange(): void
    {
        $dir = realpath((string) getenv('NEXORA_B4_EXCHANGE'));
        if (! $dir || ! preg_match('/b4-exchange-[a-f0-9]{16}$/', $dir)) {
            $this->markTestSkipped('Private orchestrated exchange only.');
        }
        $request = json_decode(file_get_contents($dir.'/request.json'), true);
        [$owner,$actor,$r,$admin,$codes,$branch] = $this->cloudFixture();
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
        $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $this->budgets(2)]));
        $issued = $admin->execute($r, 'manifest.issue', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 2, 'commercial_revision' => 1]));
        $this->write($dir, 'license1', $admin->manifest($r, $owner->tenant_id, $i['installation_uuid'], 1));
        $this->read($dir, 'rotate');
        $admin->execute($r, 'key.rotate', null, $this->command(['revision' => 1, 'target_kid' => null, ...$this->factor($codes[2])]));
        $admin->execute($r, 'manifest.issue', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 3, 'commercial_revision' => 1]));
        $this->write($dir, 'license2', ['keys' => $admin->inspect($r), 'manifest' => $admin->manifest($r, $owner->tenant_id, $i['installation_uuid'], 2)]);
        $this->read($dir, 'revoke');
        $pub = $admin->inspect($r);
        $vault = DB::table('cloud_offline_vault')->first();
        $admin->execute($r, 'key.revoke', null, $this->command(['revision' => 2, 'target_kid' => $vault->active_kid, ...$this->factor($codes[3])]));
        $admin->execute($r, 'manifest.revoke', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 4]));
        $this->write($dir, 'revocation', ['keys' => $admin->inspect($r), 'manifest' => $admin->manifest($r, $owner->tenant_id, $i['installation_uuid'], 3)]);
        $ack = $this->read($dir, 'ack');
        $result = $admin->execute($r, 'revocation.receive', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 5, 'receipt' => $ack['receipt']]));
        $this->assertFalse($result['capacity_released']);
        $this->assertSame(2, $admin->inspect($r, $owner->tenant_id)['held_budgets']['employee']);
        $this->assertSame(0, DB::table('sales')->count());
        $this->assertSame(0, DB::table('payments')->count());
        $this->write($dir, 'finished', ['confirmed' => true, 'database' => DB::getDatabaseName(), 'application_key_digest' => hash('sha256', config('app.key')), 'sales' => 0, 'payments' => 0]);
    }

    private function write(string $dir, string $name, array $data): void
    {
        file_put_contents($dir.'/'.$name.'.pending', json_encode($data, JSON_THROW_ON_ERROR));
        rename($dir.'/'.$name.'.pending', $dir.'/'.$name.'.json');
    }

    private function read(string $dir, string $name): array
    {
        $end = microtime(true) + 240;
        while (! is_file($dir.'/'.$name.'.json')) {
            if (is_file($dir.'/abort.json')) {
                throw new \RuntimeException('Orchestrator cancelled public exchange');
            }if (microtime(true) > $end) {
                throw new \RuntimeException('Public exchange timed out:'.$name);
            }usleep(100000);
        }

        return json_decode(file_get_contents($dir.'/'.$name.'.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
