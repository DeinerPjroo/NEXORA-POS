<?php

namespace Tests\Feature;

use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\LocalNetwork;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

final class LocalIdentityConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_concurrent_delegation_and_session_do_not_duplicate_authority(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO B3 race', 'business_type' => 'restaurant', 'branch_name' => 'Local', 'name' => 'Local owner', 'email' => 'b3-race@example.test', 'password' => 'Synthetic-Race-923!']);
        $settings = ['local_server.identity_experiment' => true, 'local_server.network' => true, 'local_server.installation' => (string) Str::uuid(), 'local_server.boot_uuid' => (string) Str::uuid(), 'local_server.tenant' => $owner->tenant_id, 'local_server.branch' => (int) DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id'), 'local_server.public_url' => 'https://127.0.0.1:5448', 'local_server.ca_fingerprint' => 'synthetic-only'];
        config($settings);
        $credential = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $n = app(LocalNetwork::class);
            app(LocalIdentity::class)->anchor($owner);
            $i = $n->invite($owner, ['idempotency_key' => (string) Str::uuid()]);
            parse_str(parse_url($i['url'], PHP_URL_FRAGMENT), $f);
            $d = ['id' => $f['invite'], 'installation' => config('local_server.installation'), 'secret' => $f['secret'], 'request_key' => (string) Str::uuid(), 'device_uuid' => (string) Str::uuid(), 'name' => 'SIMULADO race'];
            $claim = $n->request($d);
            $n->change($owner, ['id' => $f['invite'], 'revision' => 1, 'action' => 'approve', 'idempotency_key' => (string) Str::uuid()]);

            return $n->complete(['id' => $f['invite'], 'installation' => config('local_server.installation'), 'claim_secret' => $claim['claim_secret']])['credential'];
        });
        $input = ['operation' => 'local.identity.issue', 'actor_id' => $owner->id, 'settings' => $settings, 'credential' => $credential];
        $results = array_column($this->race([$input, $input]), 'status');
        sort($results);
        $this->assertSame([200, 409], $results);
        $this->assertSame(1, DB::table('local_identity_grants')->count());
        $input['operation'] = 'local.identity.authorize';
        $results = array_column($this->race([$input, $input]), 'status');
        $this->assertSame([200, 200], $results);
        $this->assertSame(1, DB::table('local_identity_sessions')->count());
        $this->assertSame(1, DB::table('local_identity_events')->where('kind', 'session_started')->count());
    }
}
