<?php

namespace Tests\Feature;

use App\Domains\Identity\LocalNetwork;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\BranchAccess;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class LocalNetworkPolicyTest extends TestCase
{
    private function rejects(int $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Operation should have failed');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($code, $e->getStatusCode());
        }
    }

    public function test_pairing_expiry_scope_replay_actor_changes_and_event_integrity(): void
    {
        PermissionCatalog::seed();
        $register = fn ($n) => app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO LAN '.$n, 'business_type' => 'restaurant', 'branch_name' => 'Sede', 'name' => 'Operador', 'email' => $n.'@lan.example.test', 'password' => 'Synthetic-Test-Only-923!']);
        $owner = $register('owner');
        $other = $register('other');
        $branch = (int) DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $extra = app(TenantContext::class)->run($owner->tenant_id, fn () => Branch::create(['name' => 'Segunda sede', 'code' => 'OTRA']));
        $installation = (string) Str::uuid();
        config(['local_server.network' => true, 'local_server.tenant' => (int) $owner->tenant_id, 'local_server.branch' => $branch, 'local_server.installation' => $installation, 'local_server.public_url' => 'https://127.0.0.1:5446', 'local_server.ca_fingerprint' => 'synthetic-test-fingerprint', 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $s = app(LocalNetwork::class);
        $invite = fn () => app(TenantContext::class)->run($owner->tenant_id, fn () => $s->invite($owner, ['idempotency_key' => (string) Str::uuid()]));
        $payload = function ($i) use ($installation) {
            parse_str(parse_url($i['url'], PHP_URL_FRAGMENT), $f);

            return ['id' => $f['invite'], 'installation' => $installation, 'secret' => $f['secret'], 'request_key' => (string) Str::uuid(), 'device_uuid' => (string) Str::uuid(), 'name' => 'SIMULADO teléfono'];
        };
        $expired = $payload($invite());
        DB::table('local_network_links')->where('public_id', $expired['id'])->update(['invite_expires_at' => now()->subMinute()]);
        $this->rejects(410, fn () => $s->request($expired));
        $d = $payload($invite());
        $this->rejects(404, fn () => $s->request([...$d, 'installation' => (string) Str::uuid()]));
        $r = $s->request($d);
        $this->assertSame($r, $s->request($d));
        $this->assertSame(1, DB::table('local_network_events')->where('kind', 'requested')->count());
        $this->rejects(409, fn () => $s->request([...$d, 'request_key' => (string) Str::uuid()]));
        $claim = ['id' => $d['id'], 'installation' => $installation, 'claim_secret' => $r['claim_secret']];
        $this->rejects(409, fn () => $s->complete($claim));
        $change = fn ($who, $action, $revision = 1) => app(TenantContext::class)->run($who->tenant_id, fn () => $s->change($who, ['id' => $d['id'], 'action' => $action, 'revision' => $revision, 'idempotency_key' => (string) Str::uuid()]));
        $this->rejects(404, fn () => $change($other, 'approve'));
        $change($owner, 'approve');
        $credential = $s->complete($claim)['credential'];
        $this->assertNotNull($s->device($credential));
        $this->rejects(409, fn () => $s->complete($claim));
        $this->assertNull($s->device($credential.'wrong'));
        DB::table('local_network_links')->where('public_id', $d['id'])->update(['device_expires_at' => now()->subMinute()]);
        $this->assertNull($s->device($credential));
        DB::table('local_network_links')->where('public_id', $d['id'])->update(['device_expires_at' => now()->addHour()]);
        DB::table('users')->where('id', $owner->id)->update(['is_active' => false]);
        $this->assertNull($s->device($credential));
        DB::table('users')->where('id', $owner->id)->update(['is_active' => true, 'mfa_version' => $owner->mfa_version + 1]);
        $this->assertNull($s->device($credential));
        DB::table('users')->where('id', $owner->id)->update(['mfa_version' => $owner->mfa_version]);
        $change($owner, 'revoke', 2);
        $this->assertNull($s->device($credential));
        $this->assertSame(1, DB::table('local_network_events')->where('kind', 'revoked')->count());
        $new = $payload($invite());
        $pending = $s->request($new);
        DB::table('local_network_links')->where('public_id', $new['id'])->update(['claim_expires_at' => now()->subMinute()]);
        $this->rejects(410, fn () => $s->status(['id' => $new['id'], 'installation' => $installation, 'claim_secret' => $pending['claim_secret']]));
        app(TenantContext::class)->run($owner->tenant_id, function () use ($owner, $other, $branch) {
            app(BranchAccess::class)->run($owner, function () use ($other, $branch) {
                $this->assertSame([$branch], Branch::pluck('id')->all());
                $this->rejects(403, fn () => app(BranchAccess::class)->run($other, fn () => null));
                $this->assertSame([$branch], Branch::pluck('id')->all());
            });
        });
        app(TenantContext::class)->run($owner->tenant_id, function () use ($s, $owner, $other) {
            $events = $s->history($owner);
            $this->assertContains('revoked', array_column($events, 'kind'));
            $this->assertArrayNotHasKey('device_hash', $events[0]);
            $this->rejects(404, fn () => $s->history($other));
        });
        $this->assertSame(0, DB::table('sales')->count());
    }
}
