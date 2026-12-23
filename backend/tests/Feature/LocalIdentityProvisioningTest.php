<?php

namespace Tests\Feature;

use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\LocalNetwork;
use App\Domains\Identity\LocalProvisioning;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class LocalIdentityProvisioningTest extends TestCase
{
    public function test_expired_changed_or_overprivileged_proposals_and_reduced_owner_scope_are_rejected(): void
    {
        [$o,$u,$device] = $this->fixture();
        app(TenantContext::class)->run($o->tenant_id, function () use ($o, $u, $device) {
            $s = app(LocalProvisioning::class);
            $d = ['operation_uuid' => (string) Str::uuid(), 'user_id' => $u->id, 'device_uuid' => $device, 'expected_revision' => 0, 'permissions' => ['orders.view'], 'seconds' => 60];
            $this->denied(403, fn () => $s->prepare($o, [...$d, 'permissions' => ['cloud.subscriptions.manage']]));
            $this->denied(422, fn () => $s->prepare($o, [...$d, 'tenant_id' => 999]));
            $p = $s->prepare($o, $d);
            $password = $u->password;
            $u->password = 'Changed-Synthetic-923!';
            $u->save();
            $this->denied(409, fn () => $s->confirm($o, $p['operation_uuid'], $p['payload_hash']));
            $u->forceFill(['password' => $password])->save();
            $this->travel(61)->seconds();
            $this->denied(409, fn () => $s->confirm($o, $p['operation_uuid'], $p['payload_hash']));
            $this->assertContains('expired', array_column($s->status($o), 'state'));
            $this->travelBack();
            request()->attributes->set('local_identity', ['user_id' => $o->id, 'permissions' => ['orders.view']]);
            try {
                $s->status($o);
                $this->fail('Reduced owner session must not read administrative provisioning');
            } catch (AuthorizationException $e) {
                $this->assertTrue(true);
            } finally {
                request()->attributes->remove('local_identity');
            }
            $this->assertSame(0, DB::table('local_identity_grants')->where('tenant_id', $o->tenant_id)->count());
        });
    }

    private function denied(int $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected rejection');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($code, $e->getStatusCode());
        }
    }

    private function fixture(): array
    {
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO provision', 'business_type' => 'restaurant', 'branch_name' => 'Lab', 'name' => 'Owner', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-923!']);
        $branch = (int) DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        config(['local_server.network' => true, 'local_server.identity_experiment' => true, 'local_server.installation' => (string) Str::uuid(), 'local_server.boot_uuid' => (string) Str::uuid(), 'local_server.tenant' => $owner->tenant_id, 'local_server.branch' => $branch, 'local_server.public_url' => 'https://127.0.0.1:5448', 'local_server.ca_fingerprint' => 'synthetic-only']);

        return app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $u = new User(['name' => 'Empleado sintetico', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-923!']);
            $u->forceFill(['tenant_id' => $owner->tenant_id, 'role_id' => $owner->role_id, 'all_branches' => true, 'is_active' => true])->save();
            $u->refresh();
            app(LocalIdentity::class)->anchor($owner);
            $n = app(LocalNetwork::class);
            $i = $n->invite($owner, ['idempotency_key' => (string) Str::uuid()]);
            parse_str(parse_url($i['url'], PHP_URL_FRAGMENT), $f);
            $d = ['id' => $f['invite'], 'installation' => config('local_server.installation'), 'secret' => $f['secret'], 'request_key' => (string) Str::uuid(), 'device_uuid' => (string) Str::uuid(), 'name' => 'SIMULADO dispositivo'];
            $c = $n->request($d);
            $n->change($owner, ['id' => $f['invite'], 'revision' => 1, 'action' => 'approve', 'idempotency_key' => (string) Str::uuid()]);
            $credential = $n->complete(['id' => $f['invite'], 'installation' => config('local_server.installation'), 'claim_secret' => $c['claim_secret']])['credential'];

            return [$owner, $u, $f['invite'], $credential];
        });
    }

    public function test_receipt_replay_reauthorization_revision_tampering_and_revocation(): void
    {
        [$o,$u,$device,$credential] = $this->fixture();
        app(TenantContext::class)->run($o->tenant_id, function () use ($o, $u, $device, $credential) {
            $s = app(LocalProvisioning::class);
            $d = ['operation_uuid' => (string) Str::uuid(), 'user_id' => $u->id, 'device_uuid' => $device, 'expected_revision' => 0, 'permissions' => ['orders.view'], 'seconds' => 3600];
            $p = $s->prepare($o, $d);
            $this->assertSame($p, $s->prepare($o, $d));
            $this->assertNull($p['confirmed_at']);
            $this->assertSame(0, DB::table('local_identity_grants')->where('tenant_id', $o->tenant_id)->count());
            $this->denied(409, fn () => $s->prepare($o, [...$d, 'seconds' => 60]));
            $this->denied(409, fn () => $s->confirm($o, $p['operation_uuid'], str_repeat('0', 64)));
            $raw = DB::table('local_identity_receipts')->where('operation_uuid', $p['operation_uuid'])->value('payload');
            DB::table('local_identity_receipts')->where('operation_uuid', $p['operation_uuid'])->update(['payload' => '{}']);
            $this->denied(409, fn () => $s->confirm($o, $p['operation_uuid'], $p['payload_hash']));
            DB::table('local_identity_receipts')->where('operation_uuid', $p['operation_uuid'])->update(['payload' => $raw]);
            $r = $s->confirm($o, $p['operation_uuid'], $p['payload_hash']);
            $this->assertSame($r, $s->confirm($o, $p['operation_uuid'], $p['payload_hash']));
            $this->assertSame(1, $r['result']['revision']);
            $req = Request::create('/api/v1/orders', 'GET', [], [LocalNetwork::COOKIE => $credential]);
            $req->setUserResolver(fn () => $u);
            $req->setLaravelSession(app('session')->driver('array'));
            $req->session()->start();
            $req->session()->regenerate();
            app(LocalIdentity::class)->authorize($req);
            $u->password = 'Updated-Synthetic-923!';
            $u->save();
            $this->denied(403, fn () => app(LocalIdentity::class)->authorize($req));
            $next = [...$d, 'operation_uuid' => (string) Str::uuid(), 'expected_revision' => 1];
            $p2 = $s->prepare($o, $next);
            $stale = $s->prepare($o, [...$next, 'operation_uuid' => (string) Str::uuid()]);
            $r2 = $s->confirm($o, $p2['operation_uuid'], $p2['payload_hash']);
            $this->assertSame(2, $r2['result']['revision']);
            $this->assertNotSame($r['result']['grant_uuid'], $r2['result']['grant_uuid']);
            $this->denied(409, fn () => $s->confirm($o, $stale['operation_uuid'], $stale['payload_hash']));
            $this->denied(401, fn () => app(LocalIdentity::class)->authorize($req));
            $req->session()->regenerate();
            app(LocalIdentity::class)->authorize($req);
            app(LocalIdentity::class)->revoke($o, $r2['result']['grant_uuid']);
            $this->assertSame($r2, $s->confirm($o, $p2['operation_uuid'], $p2['payload_hash']));
            $this->denied(403, fn () => app(LocalIdentity::class)->authorize($req));
            $installation = config('local_server.installation');
            config(['local_server.installation' => (string) Str::uuid()]);
            $this->denied(404, fn () => $s->confirm($o, $p['operation_uuid'], $p['payload_hash']));
            config(['local_server.installation' => $installation]);
            $this->assertContains('revoked', array_column($s->status($o), 'state'));
            $this->assertSame(0, DB::table('sales')->count());
        });
    }

    public function test_interrupted_confirmation_rolls_back_and_clock_quarantine_survives_outer_rollback(): void
    {
        [$o,$u,$device] = $this->fixture();
        app(TenantContext::class)->run($o->tenant_id, function () use ($o, $u, $device) {
            $s = app(LocalProvisioning::class);
            $p = $s->prepare($o, ['operation_uuid' => (string) Str::uuid(), 'user_id' => $u->id, 'device_uuid' => $device, 'expected_revision' => 0, 'permissions' => ['orders.view'], 'seconds' => 60]);
            $fail = true;
            DB::listen(function ($q) use (&$fail) {
                if ($fail && str_contains($q->sql, 'insert into `local_identity_events`') && in_array('confirmed', $q->bindings, true)) {
                    $fail = false;
                    throw new \RuntimeException('Synthetic interrupted confirmation');
                }
            });
            try {
                $s->confirm($o, $p['operation_uuid'], $p['payload_hash']);
                $this->fail('Expected interrupted operation');
            } catch (\RuntimeException $e) {
                $this->assertSame('Synthetic interrupted confirmation', $e->getMessage());
            }
            $this->assertNull(DB::table('local_identity_receipts')->where('operation_uuid', $p['operation_uuid'])->value('confirmed_at'));
            $this->assertSame(0, DB::table('local_identity_grants')->where('tenant_id', $o->tenant_id)->count());
            $s->confirm($o, $p['operation_uuid'], $p['payload_hash']);
            DB::beginTransaction();
            $this->travel(-30)->seconds();
            $this->denied(423, fn () => app(LocalIdentity::class)->clock());
            DB::rollBack();
            $this->travelBack();
            $this->denied(423, fn () => app(LocalIdentity::class)->clock());
            $this->assertTrue((bool) DB::table('local_identity_clocks')->where('installation_uuid', config('local_server.installation'))->value('quarantined'));
            $this->assertSame(1, DB::table('local_identity_clock_events')->where('installation_uuid', config('local_server.installation'))->count());
        });
    }
}
