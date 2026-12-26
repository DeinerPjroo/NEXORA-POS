<?php

namespace Tests\Feature;

use App\Domains\Identity\OfflineManifestVerifier;
use App\Domains\Identity\OfflineSignedControl;
use App\Models\CloudUser;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\CloudOfflineFixture;
use Tests\TestCase;

final class CloudOfflinePanelTest extends TestCase
{
    use CloudOfflineFixture;
    use DatabaseTransactions;

    public function test_local_read_route_requires_login_and_cannot_enable_runtime(): void
    {
        $this->getJson('/api/v1/local-commercial/status')->assertUnauthorized();
        [$owner] = $this->cloudFixture();
        $this->actingAs($owner);
        $response = $this->withHeaders(['Origin' => 'http://127.0.0.1:5173'])->getJson('/api/v1/local-commercial/status')->assertStatus(503);
        $this->assertStringNotContainsString('control_token', $response->getContent());
        $this->postJson('/api/v1/local-commercial/status', ['enabled' => true])->assertStatus(405);
    }

    public function test_panel_projection_receipts_revisions_and_tenant_permissions(): void
    {
        if (getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') !== '6-B4') {
            $this->markTestSkipped('Registered3322 only.');
        }
        [$u,$actor,$r,$admin,$codes,$branch] = $this->cloudFixture();
        $admin->execute($r, 'key.bootstrap', null, $this->command(['revision' => 0, 'target_kid' => null, ...$this->factor($codes[0])]));
        $keys = $admin->inspect($r);
        $this->assertCount(1, $keys['keys']);
        $this->assertArrayNotHasKey('encrypted_secret', (array) $keys['keys'][0]);
        $admin->execute($r, 'policy.configure', $u->tenant_id, $this->command(['revision' => 0, 'window_seconds' => 86400, 'device_limit' => 2]));
        [$i,$secret] = $this->registerInstallation($admin, $r, $u->tenant_id, $branch, (string) Str::uuid());
        $admin->execute($r, 'allocation.configure', $u->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $this->budgets(2)]));
        $issued = $admin->execute($r, 'manifest.issue', $u->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 2, 'commercial_revision' => 1]));
        $projection = $admin->inspect($r, $u->tenant_id);
        $this->assertSame(1, $projection['installations_total']);
        $this->assertSame('active', $projection['installations'][0]['effective_state']);
        $this->assertSame('local_cloud', $projection['installations'][0]['modality']);
        $this->assertSame($branch, $projection['branches'][0]->id);
        $this->assertSame(1, $projection['commercial_revision']);
        $this->assertSame([86400, 259200, 604800, 1296000, 2592000], $projection['windows']);
        $renewed = $admin->execute($r, 'manifest.issue', $u->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 3, 'commercial_revision' => 1]));
        $this->assertSame(2, $renewed['manifest_revision']);
        $revoke = $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 4]);
        $revoked = $admin->execute($r, 'manifest.revoke', $u->tenant_id, $revoke);
        $manifest = $admin->manifest($r, $u->tenant_id, $i['installation_uuid'], 3);
        $claims = json_decode(OfflineManifestVerifier::decode64(explode('.', $manifest['compact'])[1]), true);
        $receipt = OfflineSignedControl::sign(['schema_version' => 2, 'installation_uuid' => $i['installation_uuid'], 'tenant_uuid' => $claims['tenant_uuid'], 'branch_uuid' => $claims['branch_uuid'], 'license_uuid' => $claims['license_uuid'], 'manifest_revision' => 3, 'digest' => $revoked['digest'], 'operation_uuid' => $revoke['operation_id'], 'phase' => 'revocation_received'], OfflineSignedControl::RECEIPT, $i['installation_uuid'], $secret);
        $ack = $admin->execute($r, 'revocation.receive', $u->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 5, 'receipt' => $receipt]));
        $this->assertSame(hash('sha256', $receipt), $ack['receipt_sha256']);
        $history = $admin->inspect($r, $u->tenant_id, $i['installation_uuid']);
        $this->assertSame(3, $history['history_total']);
        $this->assertSame($receipt, $history['receipts'][0]['result']['verified_receipt']);
        $this->assertSame('revocation_received', $history['installation']['state']);
        $this->assertFalse($history['receipts'][0]['result']['capacity_released']);
        $this->assertStringNotContainsString('encrypted_secret', json_encode($projection));
        $this->assertStringNotContainsString(config('app.key'), json_encode($projection));
        try {
            $admin->inspect($r, $u->tenant_id + 10000, $i['installation_uuid']);
            $this->fail('Foreign scope');
        } catch (ModelNotFoundException $e) {
            $this->assertTrue(true);
        }
        $r->session()->forget('cloud.mfa_verified');
        try {
            $admin->inspect($r, $u->tenant_id);
            $this->fail('MFA required');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $r->session()->put('cloud.mfa_verified', 1);
        $denied = CloudUser::create(['name' => 'SIMULADO sin permisos', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-923!', 'role' => 'operator', 'is_active' => true, 'auth_version' => 1, 'mfa_enabled_at' => now()]);
        Auth::guard('cloud')->setUser($denied);
        try {
            $admin->inspect($r, $u->tenant_id);
            $this->fail('Permission required');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
