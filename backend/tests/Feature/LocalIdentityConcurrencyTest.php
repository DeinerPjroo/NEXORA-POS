<?php

namespace Tests\Feature;

use App\Domains\Identity\LocalEnrollment;
use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\LocalNetwork;
use App\Domains\Identity\LocalProvisioning;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

final class LocalIdentityConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_concurrent_delegation_and_session_do_not_duplicate_authority(): void
    {
        [$owner,$settings,$credential] = $this->fixture();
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

    private function fixture(): array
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

        return [$owner, $settings, $credential];
    }

    public function test_confirming_same_receipt_concurrently_has_one_durable_result(): void
    {
        [$owner,$settings,$credential] = $this->fixture();
        $proposal = app(TenantContext::class)->run($owner->tenant_id, fn () => app(LocalProvisioning::class)->prepare($owner, ['operation_uuid' => (string) Str::uuid(), 'user_id' => $owner->id, 'device_uuid' => explode('.', $credential)[0], 'permissions' => ['orders.view'], 'expected_revision' => 0, 'seconds' => 3600]));
        $input = ['operation' => 'local.provision.confirm', 'actor_id' => $owner->id, 'settings' => $settings, 'operation_uuid' => $proposal['operation_uuid'], 'payload_hash' => $proposal['payload_hash']];
        $results = $this->race([$input, $input]);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $this->assertSame($results[0]['receipt'], $results[1]['receipt']);
        $this->assertSame(1, DB::table('local_identity_grants')->count());
        $this->assertSame(1, DB::table('local_identity_events')->where('kind', 'confirmed')->count());
        $this->assertNotNull(DB::table('local_identity_receipts')->where('operation_uuid', $proposal['operation_uuid'])->value('confirmed_at'));
    }

    public function test_concurrent_enrollment_completion_changes_credentials_once(): void
    {
        [$owner, $settings, $credential] = $this->fixture();
        $data = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner, $credential) {
            $role = Role::create(['name' => 'SIMULADO mesero']);
            $role->permissions()->syncWithPivotValues($owner->role->permissions->where('key', 'orders.view')->pluck('id')->all(), ['tenant_id' => $owner->tenant_id]);
            $u = new User(['name' => 'Empleado race', 'email' => 'b3-enrollment-race@example.test', 'password' => 'Synthetic-Race-923!']);
            $u->forceFill(['tenant_id' => $owner->tenant_id, 'role_id' => $role->id, 'all_branches' => true, 'is_active' => true])->save();
            $device = app(LocalNetwork::class)->device($credential);
            app(LocalIdentity::class)->issue($owner, $owner, $device, ['branches.manage', 'team.credentials', 'orders.view'], 3600);
            $r = Request::create('/api/v1/local-network/enrollment', 'POST', [], [LocalNetwork::COOKIE => $credential]);
            $r->setUserResolver(fn () => $owner);
            $r->setLaravelSession(app('session')->driver('array'));
            $r->session()->start();
            $r->session()->regenerate();
            $s = app(LocalEnrollment::class);
            $p = ['id' => (string) Str::uuid(), 'email' => $u->email, 'purpose' => 'enroll', 'claim_secret' => bin2hex(random_bytes(32))];
            $s->request($r, $p);
            $s->decide($r, ['id' => $p['id'], 'operation_uuid' => (string) Str::uuid(), 'action' => 'approve', 'identity_confirmed' => true, 'current_password' => 'Synthetic-Race-923!', 'method' => 'totp']);

            return ['id' => $p['id'], 'claim_secret' => $p['claim_secret'], 'current_password' => 'Synthetic-Race-923!', 'password' => 'Private-Race-Employee-9123!', 'pin' => '918273', 'method' => 'totp'];
        });
        $input = ['operation' => 'local.enrollment.complete', 'actor_id' => $owner->id, 'settings' => $settings, 'credential' => $credential, 'data' => $data];
        $results = $this->race([$input, $input]);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $this->assertSame($results[0]['receipt'], $results[1]['receipt']);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'local.enrollment.completed')->count());
        $this->assertSame(2, (int) DB::table('users')->where('email', 'b3-enrollment-race@example.test')->value('security_revision'));
        $this->assertSame('completed', DB::table('local_identity_enrollments')->where('id', $data['id'])->value('state'));
    }
}
