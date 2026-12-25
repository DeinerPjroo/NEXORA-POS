<?php

namespace Tests\Feature;

use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\OfflineLicenseLedger;
use App\Domains\Identity\OfflineManifestVerifier;
use App\Domains\Identity\OfflinePublicKeySet;
use App\Domains\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\CloudOfflineFixture;
use Tests\TestCase;

final class CloudOfflineRecipientTest extends TestCase
{
    use CloudOfflineFixture;

    public function test_issuance_renewal_recipient_compatibility_and_scope_are_real(): void
    {
        [$owner, $actor, $r, $admin, $codes, $branch] = $this->cloudFixture();
        $admin->execute($r, 'key.bootstrap', null, $this->command(['revision' => 0, 'target_kid' => null, ...$this->factor($codes[0])]));
        $admin->execute($r, 'policy.configure', $owner->tenant_id, $this->command(['revision' => 0, 'window_seconds' => 86400, 'device_limit' => 4]));
        [$i] = $this->registerInstallation($admin, $r, $owner->tenant_id, $branch, (string) Str::uuid());
        $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $this->budgets(2)]));
        $data = $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 2, 'commercial_revision' => 1]);
        $issued = $admin->execute($r, 'manifest.issue', $owner->tenant_id, $data);
        $this->assertSame($issued, $admin->execute($r, 'manifest.issue', $owner->tenant_id, $data));
        $this->assertSame(1, DB::table('cloud_offline_issuances')->count());
        $raw = $admin->manifest($r, $owner->tenant_id, $i['installation_uuid'], 1);
        $pub = $admin->inspect($r);
        $trusted = OfflinePublicKeySet::verify($pub['bundle'], $pub['root_kid'], OfflineManifestVerifier::decode64($pub['root_public']));
        $v = OfflineManifestVerifier::verify($raw['compact'], $trusted['public_keys']);
        $this->assertSame($owner->tenant->public_id, $v->claims['tenant_uuid']);
        $this->assertSame($issued['offline_deadline'], $v->claims['offline_deadline']);
        $settings = ['local_server.identity_experiment' => true, 'local_server.network' => true, 'local_server.installation' => $i['installation_uuid'], 'local_server.boot_uuid' => (string) Str::uuid(), 'local_server.tenant' => $owner->tenant_id, 'local_server.branch' => $branch];
        config($settings);
        app(TenantContext::class)->run($owner->tenant_id, fn () => app(LocalIdentity::class)->anchor($owner));
        $ledger = new OfflineLicenseLedger($trusted['public_keys']);
        $binding = array_intersect_key($v->claims, array_flip(['installation_uuid', 'license_uuid', 'tenant_uuid', 'branch_uuid']));
        $ledger->register($owner, $binding);
        $ledger->receive($owner, $raw['compact'], (string) Str::uuid());
        $this->assertTrue($ledger->current($owner)['can_start']);
        config(['local_server.identity_experiment' => false]);
        $renewed = $admin->execute($r, 'manifest.issue', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 3, 'commercial_revision' => 1]));
        $this->assertSame(2, $renewed['manifest_revision']);
        $this->denied(404, fn () => $admin->manifest($r, $owner->tenant_id + 9999, $i['installation_uuid'], 1));
        $this->denied(409, fn () => $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $this->budgets(1)])));
        $this->assertSame(2, $admin->inspect($r, $owner->tenant_id, $i['installation_uuid'])['history_total']);
        $this->assertSame(0, DB::table('sales')->count());
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('cash_movements')->count());
    }

    private function denied(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected rejection.');
        } catch (ModelNotFoundException $e) {
            $this->assertSame(404, $status);
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }
}
