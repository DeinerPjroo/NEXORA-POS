<?php

namespace Tests\Feature;

use App\Domains\Cloud\ExperimentalCloudSigningCustody;
use App\Domains\Identity\OfflineManifestVerifier;
use App\Domains\Identity\OfflinePublicKeySet;
use App\Domains\Identity\OfflineSignedControl;
use App\Models\CloudUser;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\CloudOfflineFixture;
use Tests\TestCase;
use Tests\Unit\OfflineCommercialManifestTest;

final class CloudOfflineAdministrationTest extends TestCase
{
    use CloudOfflineFixture;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') !== '6-B4') {
            $this->markTestSkipped('Registered3322 evaluator only.');
        }
    }

    private function denied(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected rejection.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status, $e->getStatusCode());
        } catch (ValidationException $e) {
            $this->assertSame(422, $status);
        }
    }

    private array $cookies = [];

    private ?string $csrf = null;

    private function cloudCall(string $method, string $path, array $data = [])
    {
        app('auth')->forgetGuards();
        $response = $this->withCredentials()->withUnencryptedCookies($this->cookies)->json($method, '/api/v1/cloud/'.$path, $data, ['Origin' => 'http://127.0.0.1:5173', ...($this->csrf ? ['X-XSRF-TOKEN' => $this->csrf] : [])]);
        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = $cookie->getValue();
            if ($cookie->getName() === 'NEXORA-CLOUD-XSRF') {
                $this->csrf = $cookie->getValue();
            }
        }

        return $response;
    }

    public function test_http_requires_cloud_mfa_csrf_and_returns_only_public_custody_data(): void
    {
        [, $actor, , , $codes] = $this->cloudFixture();
        $this->cloudCall('GET', 'offline/keys')->assertUnauthorized();
        $this->cloudCall('GET', 'csrf')->assertNoContent();
        $this->cloudCall('POST', 'login', ['email' => $actor->email, 'password' => 'Synthetic-Cloud-923!'])->assertOk();
        $this->cloudCall('GET', 'offline/keys')->assertUnauthorized();
        $this->cloudCall('POST', 'mfa/challenge', ['method' => 'recovery', 'credential' => $codes[6]])->assertOk();
        $data = $this->command(['revision' => 0, 'target_kid' => null, ...$this->factor($codes[0])]);
        $token = $this->csrf;
        $this->csrf = null;
        $this->cloudCall('POST', 'offline/keys/bootstrap', $data)->assertStatus(419);
        $this->csrf = $token;
        $this->cloudCall('POST', 'offline/keys/bootstrap', [...$data, 'force' => true])->assertUnprocessable();
        $this->cloudCall('POST', 'offline/keys/bootstrap', $data)->assertOk();
        $public = $this->cloudCall('GET', 'offline/keys')->assertOk()->json('data');
        $this->assertArrayHasKey('bundle', $public);
        $this->assertStringNotContainsString('encrypted_secret', json_encode($public));
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertSame(0, DB::table('sales')->count());
    }

    public function test_permissions_mfa_custody_rotation_and_key_revocation_are_audited(): void
    {
        [$owner, $actor, $r, $admin, $codes] = $this->cloudFixture();
        $data = $this->command(['revision' => 0, 'target_kid' => null, ...$this->factor($codes[0])]);
        $other = CloudUser::create(['name' => 'Operador ficticio', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-Cloud-923!', 'role' => 'operator', 'is_active' => true, 'auth_version' => 1, 'mfa_enabled_at' => now()]);
        Auth::guard('cloud')->setUser($other);
        $this->denied(403, fn () => $admin->execute($r, 'key.bootstrap', null, $data));
        Auth::guard('cloud')->setUser($actor);
        $r->session()->forget('cloud.mfa_verified');
        $this->denied(403, fn () => $admin->execute($r, 'key.bootstrap', null, $data));
        $r->session()->put('cloud.mfa_verified', 1);
        $this->denied(422, fn () => $admin->execute($r, 'key.bootstrap', null, [...$data, 'credential' => 'INVALID']));
        $this->assertSame(0, DB::table('cloud_offline_keys')->count());
        $first = $admin->execute($r, 'key.bootstrap', null, $data);
        $this->assertSame($first, $admin->execute($r, 'key.bootstrap', null, $data));
        $this->assertSame(1, DB::table('cloud_offline_keys')->count());
        $this->assertSame(1, DB::table('cloud_audit_logs')->where('action', 'cloud.offline.key.bootstrap')->count());
        $pub = $admin->inspect($r);
        $root = OfflineManifestVerifier::decode64($pub['root_public']);
        $trusted1 = OfflinePublicKeySet::verify($pub['bundle'], $pub['root_kid'], $root);
        $this->assertCount(1, $trusted1['public_keys']);
        $this->assertStringNotContainsString('encrypted_secret', json_encode($pub));
        $this->assertNotSame('', DB::table('cloud_offline_keys')->value('encrypted_secret'));
        $admin->execute($r, 'key.rotate', null, $this->command(['revision' => 1, 'target_kid' => null, ...$this->factor($codes[1])]));
        $pub2 = $admin->inspect($r);
        $trusted2 = OfflinePublicKeySet::verify($pub2['bundle'], $pub['root_kid'], $root, ['revision' => $trusted1['revision'], 'digest' => $trusted1['digest']]);
        $this->assertCount(2, $trusted2['public_keys']);
        try {
            OfflinePublicKeySet::verify($pub['bundle'], $pub['root_kid'], $root, ['revision' => 2, 'digest' => $trusted2['digest']]);
            $this->fail('Old keyset accepted');
        } catch (\InvalidArgumentException $e) {
            $this->assertTrue(true);
        }
        $admin->execute($r, 'key.revoke', null, $this->command(['revision' => 2, 'target_kid' => $first['active_kid'], ...$this->factor($codes[2])]));
        $pub3 = $admin->inspect($r);
        $keys3 = OfflinePublicKeySet::verify($pub3['bundle'], $pub['root_kid'], $root, ['revision' => 2, 'digest' => $trusted2['digest']]);
        $this->assertArrayNotHasKey($first['active_kid'], $keys3['public_keys']);
        $crypto = Crypt::getFacadeRoot();
        Crypt::swap(new Encrypter(random_bytes(32), 'AES-256-CBC'));
        try {
            app(ExperimentalCloudSigningCustody::class)->sign(OfflineCommercialManifestTest::claims());
            $this->fail('Another application key decrypted custody');
        } catch (DecryptException $e) {
            $this->assertTrue(true);
        } finally {
            Crypt::swap($crypto);
        }
        config(['local_server.identity_experiment' => true]);
        $this->denied(503, fn () => app(ExperimentalCloudSigningCustody::class)->publicSet());
        config(['local_server.identity_experiment' => false]);
        $actor->is_active = false;
        $actor->save();
        $this->denied(401, fn () => $admin->inspect($r));
    }

    public function test_pending_revocation_retains_budget_and_release_requires_ack_expiry_and_factors(): void
    {
        [$owner, $actor, $r, $admin, $codes, $branch] = $this->cloudFixture();
        $admin->execute($r, 'key.bootstrap', null, $this->command(['revision' => 0, 'target_kid' => null, ...$this->factor($codes[0])]));
        $admin->execute($r, 'policy.configure', $owner->tenant_id, $this->command(['revision' => 0, 'window_seconds' => 86400, 'device_limit' => 4]));
        $branchUuid = (string) Str::uuid();
        [$i, $ackSecret] = $this->registerInstallation($admin, $r, $owner->tenant_id, $branch, $branchUuid);
        [$second] = $this->registerInstallation($admin, $r, $owner->tenant_id, $branch, $branchUuid);
        $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $this->budgets(2)]));
        $admin->execute($r, 'manifest.issue', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 2, 'commercial_revision' => 1]));
        $revoked = $admin->execute($r, 'manifest.revoke', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 3]));
        $this->denied(409, fn () => $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $second['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $this->budgets(2)])));
        $this->assertSame(2, $admin->inspect($r, $owner->tenant_id)['held_budgets']['employee']);
        $release = $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 4, ...$this->factor($codes[1])]);
        $this->denied(409, fn () => $admin->execute($r, 'allocation.release', $owner->tenant_id, $release));
        $receipt = OfflineSignedControl::sign(['schema_version' => 1, 'installation_uuid' => $i['installation_uuid'], 'license_uuid' => $i['license_uuid'], 'manifest_revision' => $revoked['manifest_revision'], 'digest' => $revoked['digest'], 'phase' => 'revocation_received'], OfflineSignedControl::RECEIPT, $i['installation_uuid'], $ackSecret);
        $ack = $admin->execute($r, 'revocation.receive', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 4, 'receipt' => $receipt]));
        $this->assertFalse($ack['capacity_released']);
        $release = [...$release, 'revision' => 5];
        $this->denied(409, fn () => $admin->execute($r, 'allocation.release', $owner->tenant_id, $release));
        $this->travel(2)->days(); // Cloud fixture time only; never Windows or B3 anchors.
        try {
            $this->denied(422, fn () => $admin->execute($r, 'allocation.release', $owner->tenant_id, [...$release, 'credential' => 'INVALID']));
            $result = $admin->execute($r, 'allocation.release', $owner->tenant_id, $release);
            $this->assertTrue($result['capacity_released']);
            $this->assertSame($result, $admin->execute($r, 'allocation.release', $owner->tenant_id, $release));
            $this->assertSame(0, $admin->inspect($r, $owner->tenant_id)['held_budgets']['employee']);
            $allocated = $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $second['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $this->budgets(2)]));
            $this->assertSame(2, $allocated['held_budgets']['employee']);
        } finally {
            $this->travelBack();
        }
    }

    public function test_unlimited_contract_requires_finite_allocations_and_compromise_holds_capacity(): void
    {
        [$owner, $actor, $r, $admin, $codes, $branch] = $this->cloudFixture(true);
        $key = $admin->execute($r, 'key.bootstrap', null, $this->command(['revision' => 0, 'target_kid' => null, ...$this->factor($codes[0])]));
        $admin->execute($r, 'policy.configure', $owner->tenant_id, $this->command(['revision' => 0, 'window_seconds' => 259200, 'device_limit' => 4]));
        [$i] = $this->registerInstallation($admin, $r, $owner->tenant_id, $branch, (string) Str::uuid());
        $bad = $this->budgets(1);
        $bad['employee'] = null;
        $this->denied(422, fn () => $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $bad])));
        $bad['employee'] = 1.5;
        $this->denied(422, fn () => $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $bad])));
        $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $this->budgets(1000000)]));
        $admin->execute($r, 'manifest.issue', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 2, 'commercial_revision' => 1]));
        $reduced = $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 3, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $this->budgets(1)]));
        $this->assertSame(1, $reduced['budgets']['employee']);
        $this->assertSame(1000000, $reduced['held_budgets']['employee']);
        $admin->execute($r, 'key.revoke', null, $this->command(['revision' => 1, 'target_kid' => $key['active_kid'], ...$this->factor($codes[1])]));
        $row = $admin->inspect($r, $owner->tenant_id, $i['installation_uuid'])['installation'];
        $this->assertSame(1, $row['security_hold']);
        $this->assertSame(1000000, $admin->inspect($r, $owner->tenant_id)['held_budgets']['employee']);
        $this->denied(409, fn () => $admin->execute($r, 'manifest.issue', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 4, 'commercial_revision' => 1])));
        $this->assertSame(0, DB::table('sales')->count());
        $this->assertSame(0, DB::table('payments')->count());
    }
}
