<?php

namespace Tests\Feature;

use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\LocalNetwork;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Identity\ScreenSecurity;
use App\Domains\Identity\Totp;
use App\Domains\Tenancy\TenantContext;
use App\Models\CloudUser;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class LocalIdentityTest extends TestCase
{
    public function test_experiment_guard_rejects_production_replica_socket_and_main_port(): void
    {
        config(['local_server.identity_experiment' => true, 'local_server.network' => true, 'local_server.boot_uuid' => (string) Str::uuid()]);
        $identity = app(LocalIdentity::class);
        $identity->guard();
        $this->assertTrue(true);
        $env = app()->environment();
        app()->instance('env', 'production');
        $this->denied(503, fn () => $identity->guard());
        app()->instance('env', $env);
        foreach (['read' => ['host' => '127.0.0.1'], 'write' => ['host' => '127.0.0.1'], 'unix_socket' => 'not-authorized', 'port' => 3323] as $key => $value) {
            $previous = config('database.connections.mysql.'.$key);
            config(['database.connections.mysql.'.$key => $value]);
            $this->denied(503, fn () => $identity->guard());
            config(['database.connections.mysql.'.$key => $previous]);
        }
        config(['local_server.identity_experiment' => false]);
        $this->denied(503, fn () => $identity->guard());
    }

    public function test_native_local_login_permissions_and_rate_limit_without_cloud(): void
    {
        Http::preventStrayRequests();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO login B3', 'business_type' => 'restaurant', 'branch_name' => 'Local', 'name' => 'Local operator', 'email' => 'offline@example.test', 'password' => 'Synthetic-Offline-923!']);
        $issuer = $owner;
        $employee = new User(['name' => 'SIMULADO local employee', 'email' => 'offline-auth@example.test', 'password' => 'Synthetic-Offline-923!']);
        $employee->forceFill(['tenant_id' => $issuer->tenant_id, 'role_id' => DB::table('roles')->where('tenant_id', $issuer->tenant_id)->where('is_owner', false)->orderBy('id')->value('id'), 'is_active' => true, 'all_branches' => true])->save();
        $owner = $employee->refresh();
        $branch = (int) DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $secret = bin2hex(random_bytes(32));
        config(['local_server.identity_experiment' => true, 'local_server.network' => true, 'local_server.installation' => (string) Str::uuid(), 'local_server.boot_uuid' => (string) Str::uuid(), 'local_server.tenant' => $owner->tenant_id, 'local_server.branch' => $branch, 'local_server.public_url' => 'https://127.0.0.1:5448', 'local_server.proxy_secret' => $secret, 'local_server.ca_fingerprint' => 'synthetic-only']);
        $credential = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner, $issuer) {
            $network = app(LocalNetwork::class);
            $identity = app(LocalIdentity::class);
            $identity->anchor($issuer);
            $invite = $network->invite($issuer, ['idempotency_key' => (string) Str::uuid()]);
            parse_str(parse_url($invite['url'], PHP_URL_FRAGMENT), $f);
            $d = ['id' => $f['invite'], 'installation' => config('local_server.installation'), 'secret' => $f['secret'], 'request_key' => (string) Str::uuid(), 'device_uuid' => (string) Str::uuid(), 'name' => 'SIMULADO offline'];
            $claim = $network->request($d);
            $network->change($issuer, ['id' => $f['invite'], 'revision' => 1, 'action' => 'approve', 'idempotency_key' => (string) Str::uuid()]);
            $credential = $network->complete(['id' => $f['invite'], 'installation' => config('local_server.installation'), 'claim_secret' => $claim['claim_secret']])['credential'];
            $identity->issue($issuer, $owner, $network->device($credential), ['orders.view'], 3600);

            return $credential;
        });
        $cookies = [LocalNetwork::COOKIE => $credential];
        $call = function ($method, $path, $data = [], $ip = '127.0.0.2') use (&$cookies, $secret) {
            app('auth')->forgetGuards();
            $r = $this->withCredentials()->withUnencryptedCookies($cookies)->withServerVariables(['HTTP_HOST' => '127.0.0.1:5448', 'HTTPS' => 'on'])->json($method, 'https://127.0.0.1:5448/'.$path, $data, ['Origin' => 'https://127.0.0.1:5448', 'X-Nexora-Local-Proxy' => $secret, 'X-Nexora-Peer-IP' => $ip]);
            foreach ($r->headers->getCookies() as $c) {
                $cookies[$c->getName()] = $c->getValue();
            }

            return $r;
        };
        $call('GET', 'sanctum/csrf-cookie')->assertNoContent();
        $call('POST', 'api/v1/auth/login', ['email' => $owner->email, 'password' => 'Synthetic-Offline-923!'])->assertOk();
        $call('GET', 'api/v1/auth/me')->assertOk()->assertJsonPath('permissions', ['orders.view'])->assertJsonPath('local_identity.synchronized', false);
        $call('GET', 'api/v1/products')->assertForbidden();
        $call('POST', 'api/v1/auth/logout')->assertNoContent();
        $call('GET', 'api/v1/auth/me')->assertUnauthorized();
        for ($i = 0; $i < 5; $i++) {
            $call('POST', 'api/v1/auth/login', ['email' => $owner->email, 'password' => 'wrong'], '127.0.0.3')->assertUnprocessable();
        }
        $call('POST', 'api/v1/auth/login', ['email' => $owner->email, 'password' => 'wrong'], '127.0.0.3')->assertStatus(429);
        $cookies[LocalNetwork::COOKIE] = 'tampered';
        $call('POST', 'api/v1/auth/login', ['email' => $owner->email, 'password' => 'Synthetic-Offline-923!'])->assertForbidden();
        $cookies[LocalNetwork::COOKIE] = $credential;
        $owner->forceFill(['mfa_secret' => app(Totp::class)->secret(), 'mfa_enabled_at' => now(), 'mfa_version' => 2])->save();
        $call('POST', 'api/v1/auth/login', ['email' => $owner->email, 'password' => 'Synthetic-Offline-923!'])->assertStatus(202);
        $call('GET', 'api/v1/auth/me')->assertUnauthorized();
        $call('POST', 'api/v1/auth/mfa/challenge', ['method' => 'totp', 'credential' => (new Google2FA)->oathTotp($owner->mfa_secret, intdiv(now()->timestamp, 30))])->assertOk();
        $call('GET', 'api/v1/auth/me')->assertForbidden();
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('sales')->count());
    }

    private function denied(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected local authorization rejection');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_local_delegations_use_real_credentials_permissions_devices_and_persisted_revocations(): void
    {
        Http::preventStrayRequests();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO B3', 'business_type' => 'restaurant', 'branch_name' => 'Laboratorio', 'name' => 'Local owner', 'email' => 'local-owner@example.test', 'password' => 'Synthetic-Local-923!']);
        $branch = (int) DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        config(['local_server.identity_experiment' => true, 'local_server.network' => true, 'local_server.installation' => (string) Str::uuid(), 'local_server.boot_uuid' => (string) Str::uuid(), 'local_server.tenant' => $owner->tenant_id, 'local_server.branch' => $branch, 'local_server.public_url' => 'https://127.0.0.1:5448', 'local_server.ca_fingerprint' => 'synthetic-only']);
        app(TenantContext::class)->run($owner->tenant_id, function () use ($owner, $branch) {
            $network = app(LocalNetwork::class);
            $identity = app(LocalIdentity::class);
            $identity->anchor($owner);
            $i = $network->invite($owner, ['idempotency_key' => (string) Str::uuid()]);
            parse_str(parse_url($i['url'], PHP_URL_FRAGMENT), $f);
            $d = ['id' => $f['invite'], 'installation' => config('local_server.installation'), 'secret' => $f['secret'], 'request_key' => (string) Str::uuid(), 'device_uuid' => (string) Str::uuid(), 'name' => 'SIMULADO local browser'];
            $claim = $network->request($d);
            $network->change($owner, ['id' => $f['invite'], 'revision' => 1, 'action' => 'approve', 'idempotency_key' => (string) Str::uuid()]);
            $credential = $network->complete(['id' => $f['invite'], 'installation' => config('local_server.installation'), 'claim_secret' => $claim['claim_secret']])['credential'];
            $device = $network->device($credential);
            $custom = Role::create(['name' => 'SIMULADO personalizado']);
            $custom->permissions()->syncWithPivotValues([DB::table('permissions')->where('key', 'orders.view')->value('id')], ['tenant_id' => $owner->tenant_id]);
            $users = [];
            foreach (Role::get() as $role) {
                $u = new User(['name' => 'SIMULADO '.$role->name, 'email' => 'local-'.$role->id.'@example.test', 'password' => 'Synthetic-Local-923!']);
                $u->forceFill(['tenant_id' => $owner->tenant_id, 'role_id' => $role->id, 'all_branches' => true, 'is_active' => true])->save();
                $u->refresh();
                $permissions = $role->permissions->pluck('key')->all();
                if (! $permissions) {
                    continue;
                }
                $grant = $identity->issue($owner, $u, $device, $permissions, 3600);
                $users[] = $u;
                $request = Request::create('/api/v1/orders', 'GET', [], [LocalNetwork::COOKIE => $credential]);
                $request->setUserResolver(fn () => $u);
                $request->setLaravelSession(app('session')->driver('array'));
                $request->session()->start();
                $request->session()->regenerate();
                $state = $identity->authorize($request);
                $this->assertSame($permissions ? count(array_unique($permissions)) : 0, count($state['permissions']));
                $this->assertFalse($state['synchronized']);
                $this->assertSame('not_checked', $state['cloud_connection']);
                $this->assertSame($state, $identity->authorize($request));
                $request->attributes->set('local_identity', $state);
                app()->instance('request', $request);
                $this->assertFalse($u->hasPermission('cloud.subscriptions.manage'));
                $request->attributes->remove('local_identity');
                $this->denied(409, fn () => $identity->issue($owner, $u, $device, $permissions, 3600));
            }
            $this->assertGreaterThanOrEqual(7, count($users));
            $u = $users[0];
            $r = Request::create('/api/v1/orders', 'GET', [], [LocalNetwork::COOKIE => $credential]);
            $r->setUserResolver(fn () => $u);
            $r->setLaravelSession(app('session')->driver('array'));
            $r->session()->start();
            $r->session()->regenerate();
            $identity->authorize($r);
            $hash = app(ScreenSecurity::class)->key($r);
            DB::table('local_identity_sessions')->where('session_hash', $hash)->update(['expires_at' => now()->subSecond()]);
            $this->denied(401, fn () => $identity->authorize($r));
            $r->session()->regenerate();
            $g = $identity->authorize($r)['grant'];
            DB::table('local_identity_grants')->where('public_id', $g)->update(['permissions' => '["cloud.subscriptions.manage"]']);
            $this->denied(403, fn () => $identity->authorize($r));
            $other = $users[1];
            $r->setUserResolver(fn () => $other);
            $r->session()->regenerate();
            $state = $identity->authorize($r);
            $other->password = 'Changed-Credential-923!';
            $other->save();
            $this->denied(403, fn () => $identity->authorize($r));
            $u = $users[2];
            $r->setUserResolver(fn () => $u);
            $r->session()->regenerate();
            $state = $identity->authorize($r);
            $originalGrant = DB::table('local_identity_grants')->where('public_id', $state['grant'])->first();
            $identity->revoke($owner, $state['grant']);
            $identity->revoke($owner, $state['grant']);
            $this->denied(403, fn () => $identity->authorize($r));
            $this->assertSame(1, DB::table('local_identity_events')->where('kind', 'revoked')->count());
            DB::table('local_identity_grants')->where('id', $originalGrant->id)->update(['revoked_at' => null, 'revision' => $originalGrant->revision]);
            $this->denied(403, fn () => $identity->authorize($r));
            $originalCookie = $r->cookies->get(LocalNetwork::COOKIE);
            $r->cookies->set(LocalNetwork::COOKIE, 'tampered');
            $this->denied(403, fn () => $identity->authorize($r));
            $r->cookies->set(LocalNetwork::COOKIE, $originalCookie);
            config(['local_server.branch' => $branch + 999]);
            $this->denied(403, fn () => $identity->authorize($r));
            config(['local_server.branch' => $branch]);
            $foreign = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO otra empresa', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Other owner', 'email' => 'foreign-b3@example.test', 'password' => 'Synthetic-Foreign-923!']);
            $r->setUserResolver(fn () => $foreign);
            $this->denied(403, fn () => $identity->authorize($r));
            $r->setUserResolver(fn () => new CloudUser(['name' => 'Synthetic Cloud identity']));
            $this->denied(403, fn () => $identity->authorize($r));
            $inactive = $users[3];
            $inactive->is_active = false;
            $inactive->save();
            $r->setUserResolver(fn () => $inactive);
            $this->denied(403, fn () => $identity->authorize($r));
            $active = $users[4];
            $r->setUserResolver(fn () => $active);
            $r->session()->regenerate();
            $identity->authorize($r);
            $row = DB::table('local_network_links')->where('id', $device->id)->first();
            $network->change($owner, ['id' => $row->public_id, 'revision' => $row->revision, 'action' => 'revoke', 'idempotency_key' => (string) Str::uuid()]);
            $this->denied(403, fn () => $identity->authorize($r));
            $this->travel(-30)->seconds();
            $this->denied(423, fn () => $identity->clock());
            $this->travelBack();
            $this->denied(423, fn () => $identity->clock());
            $identity->anchor($owner);
            config(['local_server.boot_uuid' => (string) Str::uuid()]);
            $this->denied(423, fn () => $identity->clock());
            $this->assertSame(0, DB::table('sales')->count());
            $this->assertSame(0, DB::table('payments')->count());
            $this->assertStringNotContainsString('Synthetic-Local-923!', DB::table('local_identity_events')->get()->toJson());
        });
        Http::assertNothingSent();
    }
}
