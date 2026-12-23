<?php

namespace Tests\Feature;

use App\Domains\Identity\LocalEnrollment;
use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\LocalNetwork;
use App\Domains\Identity\ManageEmployee;
use App\Domains\Identity\MultiFactor;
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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class LocalIdentityEnrollmentTest extends TestCase
{
    private const PASS = 'Synthetic-Enrollment-923!';

    private const ADMIN_CODE = '0123456789ABCDEF0123456789ABCDEF';

    private const EMPLOYEE_CODE = 'ABCDEF0123456789ABCDEF0123456789';

    private function fixture(bool $mfa = false): array
    {
        PermissionCatalog::seed();
        $o = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO enrollment', 'business_type' => 'restaurant', 'branch_name' => 'Lab', 'name' => 'Owner', 'email' => Str::uuid().'@example.test', 'password' => self::PASS]);
        $branch = (int) DB::table('branches')->where('tenant_id', $o->tenant_id)->value('id');
        config(['local_server.network' => true, 'local_server.identity_experiment' => true, 'local_server.installation' => (string) Str::uuid(), 'local_server.boot_uuid' => (string) Str::uuid(), 'local_server.tenant' => $o->tenant_id, 'local_server.branch' => $branch, 'local_server.public_url' => 'https://127.0.0.1:5448', 'local_server.ca_fingerprint' => 'synthetic-only']);

        return app(TenantContext::class)->run($o->tenant_id, function () use ($o, $mfa) {
            $role = Role::create(['name' => 'SIMULADO mesero']);
            $role->permissions()->syncWithPivotValues($o->role->permissions->where('key', 'orders.view')->pluck('id')->all(), ['tenant_id' => $o->tenant_id]);
            $u = new User(['name' => 'Empleado', 'email' => Str::uuid().'@example.test', 'password' => self::PASS]);
            $u->forceFill(['tenant_id' => $o->tenant_id, 'role_id' => $role->id, 'is_active' => true, 'all_branches' => true])->save();
            if ($mfa) {
                foreach ([[$o, self::ADMIN_CODE], [$u, self::EMPLOYEE_CODE]] as [$person, $code]) {
                    $person->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => app(Totp::class)->secret(), 'mfa_recovery_hashes' => [hash('sha256', $code)]])->save();
                }
            }
            $identity = app(LocalIdentity::class);
            $identity->anchor($o);
            $n = app(LocalNetwork::class);
            $i = $n->invite($o, ['idempotency_key' => (string) Str::uuid()]);
            parse_str(parse_url($i['url'], PHP_URL_FRAGMENT), $f);
            $claim = $n->request(['id' => $f['invite'], 'installation' => config('local_server.installation'), 'secret' => $f['secret'], 'request_key' => (string) Str::uuid(), 'device_uuid' => (string) Str::uuid(), 'name' => 'SIMULADO empleado']);
            $n->change($o, ['id' => $f['invite'], 'revision' => 1, 'action' => 'approve', 'idempotency_key' => (string) Str::uuid()]);
            $credential = $n->complete(['id' => $f['invite'], 'installation' => config('local_server.installation'), 'claim_secret' => $claim['claim_secret']])['credential'];
            $device = $n->device($credential);
            $identity->issue($o, $o, $device, ['branches.manage', 'team.credentials', 'orders.view'], 3600);
            $identity->issue($o, $u, $device, ['orders.view'], 3600);
            $request = function (User $user) use ($credential) {
                $r = Request::create('/api/v1/local-network/enrollment', 'POST', [], [LocalNetwork::COOKIE => $credential]);
                $r->setUserResolver(fn () => $user);
                $r->setLaravelSession(app('session')->driver('array'));
                $r->session()->start();
                $r->session()->regenerate();
                $r->session()->put('mfa_version', $user->mfa_version);

                return $r;
            };

            return [$o->refresh(), $u->refresh(), $request($o), $request($u)];
        });
    }

    private function denied(int $code, callable $f): void
    {
        try {
            $f();
            $this->fail('Expected rejection');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($code, $e->getStatusCode());
        }
    }

    private function proposal(User $u, string $purpose): array
    {
        return ['id' => (string) Str::uuid(), 'email' => $u->email, 'purpose' => $purpose, 'claim_secret' => bin2hex(random_bytes(32))];
    }

    private function approval(array $p): array
    {
        return ['id' => $p['id'], 'operation_uuid' => (string) Str::uuid(), 'action' => 'approve', 'identity_confirmed' => true, 'current_password' => self::PASS, 'method' => 'recovery', 'credential' => self::ADMIN_CODE];
    }

    public function test_assisted_enrollment_replay_revocation_expiry_and_scope(): void
    {
        [$o, $u, $admin, $employee] = $this->fixture();
        app(TenantContext::class)->run($o->tenant_id, function () use ($o, $u, $admin, $employee) {
            $s = app(LocalEnrollment::class);
            $p = $this->proposal($u, 'enroll');
            $receipt = $s->request($employee, $p);
            $this->assertSame($receipt, $s->request($employee, $p));
            $this->denied(422, fn () => $s->request($employee, [...$p, 'tenant_id' => 999]));
            $completion = ['id' => $p['id'], 'claim_secret' => $p['claim_secret'], 'current_password' => self::PASS, 'password' => 'Private-Employee-9123!', 'pin' => '918273', 'method' => 'recovery'];
            $this->denied(409, fn () => $s->complete($employee, $completion));
            $a = $this->approval($p);
            $this->denied(422, fn () => $s->decide($admin, [...$a, 'current_password' => 'wrong']));
            $approved = $s->decide($admin, $a);
            $this->assertSame($approved, $s->decide($admin, $a));
            $this->denied(422, fn () => $s->complete($employee, [...$completion, 'current_password' => 'wrong']));
            $done = $s->complete($employee, $completion);
            $this->assertSame($done, $s->complete($employee, $completion));
            $this->assertTrue($done['result']['reauthorization_required']);
            $this->assertFalse($done['result']['business_access_granted']);
            $this->assertTrue(Hash::check('Private-Employee-9123!', $u->fresh()->password));
            $this->assertTrue(Hash::check('918273', $u->fresh()->pin_hash));
            $this->assertNotNull(DB::table('local_identity_grants')->where('user_id', $u->id)->value('revoked_at'));
            $this->denied(403, fn () => app(LocalIdentity::class)->authorize($employee));
            $this->denied(409, fn () => $s->complete($employee, [...$completion, 'pin' => '123456']));
            $p = $this->proposal($u->fresh(), 'pin');
            $s->request($employee, $p);
            $s->decide($admin, [...$this->approval($p), 'action' => 'revoke']);
            $this->denied(409, fn () => $s->complete($employee, [...$completion, 'id' => $p['id'], 'claim_secret' => $p['claim_secret']]));
            $p = $this->proposal($u->fresh(), 'password');
            $s->request($employee, $p);
            $s->decide($admin, $this->approval($p));
            $this->denied(403, fn () => $s->complete($employee, ['id' => $p['id'], 'claim_secret' => $p['claim_secret'], 'password' => 'Forgotten-Reset-9123!', 'method' => 'recovery']));
            DB::table('local_identity_enrollments')->where('id', $p['id'])->update(['expires_at' => now()->subSecond()]);
            $this->assertContains('expired', array_column($s->listing($admin), 'state'));
            $this->denied(409, fn () => $s->complete($employee, ['id' => $p['id'], 'claim_secret' => $p['claim_secret'], 'method' => 'recovery']));
            $this->assertSame(1, DB::table('audit_logs')->where('action', 'local.enrollment.completed')->where('tenant_id', $o->tenant_id)->count());
        });
    }

    public function test_password_recovery_requires_admin_and_employee_factors_and_device(): void
    {
        [$o, $u, $admin, $employee] = $this->fixture(true);
        app(TenantContext::class)->run($o->tenant_id, function () use ($u, $admin, $employee) {
            $s = app(LocalEnrollment::class);
            $p = $this->proposal($u, 'password');
            $s->request($employee, $p);
            $a = $this->approval($p);
            $this->denied(422, fn () => $s->decide($admin, [...$a, 'credential' => 'wrong']));
            $done = $s->decide($admin, $a);
            $this->assertSame($done, $s->decide($admin, $a));
            $complete = ['id' => $p['id'], 'claim_secret' => $p['claim_secret'], 'password' => 'Employee-Recovered-9123!', 'method' => 'recovery', 'credential' => self::EMPLOYEE_CODE];
            $this->denied(422, fn () => $s->complete($employee, [...$complete, 'credential' => 'wrong']));
            $s->complete($employee, $complete);
            $this->assertTrue(Hash::check('Employee-Recovered-9123!', $u->fresh()->password));
            $this->assertNotNull($u->fresh()->mfa_enabled_at);
            $this->assertSame([], $u->fresh()->mfa_recovery_hashes);
            $this->denied(409, fn () => $s->complete($employee, [...$complete, 'password' => 'Different-Recovery-9123!']));
            $this->assertCount(1, $s->listing($admin));
            $employee->cookies->remove(LocalNetwork::COOKIE);
            $this->denied(403, fn () => $s->complete($employee, $complete));
        });
    }

    public function test_unprivileged_stale_session_other_installation_and_revoked_devices_are_denied(): void
    {
        [$o, $u, $admin, $employee] = $this->fixture();
        app(TenantContext::class)->run($o->tenant_id, function () use ($u, $admin, $employee) {
            $s = app(LocalEnrollment::class);
            $p = $this->proposal($u, 'pin');
            $s->request($employee, $p);
            $a = $this->approval($p);
            $this->denied(403, fn () => $s->decide($employee, $a));
            app(LocalIdentity::class)->authorize($admin);
            $hash = app(ScreenSecurity::class)->key($admin);
            DB::table('local_identity_sessions')->where('session_hash', $hash)->update(['expires_at' => now()->subSecond()]);
            $this->denied(401, fn () => $s->decide($admin, $a));
            $admin->session()->regenerate();
            $s->decide($admin, $a);
            $installation = config('local_server.installation');
            config(['local_server.installation' => (string) Str::uuid()]);
            $this->denied(423, fn () => $s->status($employee, ['id' => $p['id'], 'claim_secret' => $p['claim_secret']]));
            config(['local_server.installation' => $installation]);
            $device = app(LocalNetwork::class)->device($employee->cookie(LocalNetwork::COOKIE));
            DB::table('local_network_links')->where('id', $device->id)->update(['state' => 'revoked']);
            $this->denied(403, fn () => $s->complete($employee, ['id' => $p['id'], 'claim_secret' => $p['claim_secret'], 'current_password' => self::PASS, 'pin' => '912837', 'method' => 'totp']));
            $this->assertNull($u->fresh()->pin_hash);
            $this->assertSame('approved', DB::table('local_identity_enrollments')->where('id', $p['id'])->value('state'));
        });
    }

    public function test_approval_is_invalid_after_revoking_administrator_authority(): void
    {
        [$o, $u, $admin, $employee] = $this->fixture();
        app(TenantContext::class)->run($o->tenant_id, function () use ($o, $u, $admin, $employee) {
            $s = app(LocalEnrollment::class);
            $p = $this->proposal($u, 'pin');
            $s->request($employee, $p);
            $s->decide($admin, $this->approval($p));
            $grant = DB::table('local_identity_grants')->where('user_id', $o->id)->value('public_id');
            app(LocalIdentity::class)->revoke($o, $grant);
            $this->denied(403, fn () => $s->complete($employee, ['id' => $p['id'], 'claim_secret' => $p['claim_secret'], 'current_password' => self::PASS, 'pin' => '918273', 'method' => 'totp']));
            $this->denied(403, fn () => $s->listing($admin));
            $this->assertNull($u->fresh()->pin_hash);
            $this->assertSame('approved', DB::table('local_identity_enrollments')->where('id', $p['id'])->value('state'));
        });
    }

    public function test_personal_mfa_setup_can_finish_without_reopening_business_access(): void
    {
        [$o, $u, $admin, $employee] = $this->fixture();
        app(TenantContext::class)->run($o->tenant_id, function () use ($o, $u, $employee) {
            $identity = app(LocalIdentity::class);
            $employee->attributes->set('local_identity', $identity->authorize($employee));
            $mfa = app(MultiFactor::class);
            $setup = $mfa->begin($employee, ['current_password' => self::PASS, 'revision' => $u->fresh()->security_revision]);
            $this->assertTrue($employee->session()->has('local_mfa_setup'));
            $this->denied(403, fn () => $identity->authorize($employee));
            $employee->merge(['pending_id' => (string) Str::uuid()]);
            $this->denied(403, fn () => $identity->authorizeMfaSetup($employee));
            $employee->merge(['pending_id' => $setup['pending_id']]);
            $limited = $identity->authorizeMfaSetup($employee);
            $this->assertSame([], $limited['permissions']);
            $this->assertTrue($limited['credential_setup_only']);
            $employee->attributes->set('local_identity', $limited);
            $enabled = $mfa->enable($employee, ['current_password' => self::PASS, 'revision' => $setup['revision'], 'pending_id' => $setup['pending_id'], 'credential' => (new Google2FA)->oathTotp($setup['secret'], intdiv(now()->timestamp, 30))]);
            $this->assertTrue($enabled['enabled']);
            $this->assertCount(8, $enabled['recovery_codes']);
            $this->assertFalse($employee->session()->has('local_mfa_setup'));
            $this->denied(403, fn () => $identity->authorize($employee));
            $this->denied(403, fn () => $identity->authorizeMfaSetup($employee));
            $this->assertSame(1, DB::table('audit_logs')->where('tenant_id', $o->tenant_id)->where('action', 'auth.mfa_enabled')->count());
        });
    }

    public function test_http_personal_mfa_continuation_keeps_the_operational_routes_closed(): void
    {
        [$o, $u, $admin, $employee] = $this->fixture();
        $secret = bin2hex(random_bytes(32));
        config(['local_server.proxy_secret' => $secret]);
        $cookies = [LocalNetwork::COOKIE => $employee->cookie(LocalNetwork::COOKIE)];
        $call = function ($method, $path, $data = []) use (&$cookies, $secret) {
            app('auth')->forgetGuards();
            $r = $this->withCredentials()->withUnencryptedCookies($cookies)->withServerVariables(['HTTP_HOST' => '127.0.0.1:5448', 'HTTPS' => 'on'])->json($method, 'https://127.0.0.1:5448/'.$path, $data, ['Origin' => 'https://127.0.0.1:5448', 'X-Nexora-Local-Proxy' => $secret]);
            foreach ($r->headers->getCookies() as $cookie) {
                $cookies[$cookie->getName()] = $cookie->getValue();
            }

            return $r;
        };
        $call('POST', 'api/v1/auth/login', ['email' => $u->email, 'password' => self::PASS])->assertOk();
        $call('GET', 'api/v1/auth/me')->assertOk();
        $setup = $call('POST', 'api/v1/auth/mfa/setup', ['current_password' => self::PASS, 'revision' => $u->security_revision])->assertOk()->json();
        $call('GET', 'api/v1/auth/me')->assertForbidden();
        $call('GET', 'api/v1/orders')->assertForbidden();
        $call('POST', 'api/v1/auth/mfa/enable', ['current_password' => self::PASS, 'revision' => $setup['revision'], 'pending_id' => $setup['pending_id'], 'credential' => (new Google2FA)->oathTotp($setup['secret'], intdiv(now()->timestamp, 30))])->assertOk()->assertJsonPath('enabled', true);
        $call('GET', 'api/v1/auth/me')->assertForbidden();
    }

    public function test_another_tenant_cannot_request_or_approve_local_employee_access(): void
    {
        [$o, $u, $admin, $employee] = $this->fixture();
        $foreign = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO otra empresa', 'business_type' => 'restaurant', 'branch_name' => 'Ajena', 'name' => 'Owner ajeno', 'email' => Str::uuid().'@example.test', 'password' => self::PASS]);
        $other = new User(['name' => 'Empleado ajeno', 'email' => Str::uuid().'@example.test', 'password' => self::PASS]);
        $other->forceFill(['tenant_id' => $foreign->tenant_id, 'role_id' => DB::table('roles')->where('tenant_id', $foreign->tenant_id)->where('is_owner', false)->value('id'), 'is_active' => true, 'all_branches' => true])->save();
        $s = app(LocalEnrollment::class);
        $this->denied(403, fn () => $s->request($employee, $this->proposal($other, 'enroll')));
        $p = $this->proposal($u, 'pin');
        $s->request($employee, $p);
        $admin->setUserResolver(fn () => $foreign);
        $this->denied(403, fn () => $s->decide($admin, $this->approval($p)));
        $this->assertSame(0, DB::table('local_identity_enrollments')->where('tenant_id', $foreign->tenant_id)->count());
        $this->assertNull($other->fresh()->pin_hash);
    }

    public function test_commercial_read_only_state_blocks_new_credential_changes_but_preserves_receipts(): void
    {
        [$o, $u, $admin, $employee] = $this->fixture();
        $s = app(LocalEnrollment::class);
        $p = $this->proposal($u, 'pin');
        $s->request($employee, $p);
        $a = $this->approval($p);
        $approved = $s->decide($admin, $a);
        $q = $this->proposal($u, 'device');
        $s->request($employee, $q);
        $cloud = CloudUser::create(['name' => 'SIMULADO Cloud', 'email' => Str::uuid().'@example.test', 'password' => self::PASS, 'role' => 'owner', 'is_active' => true]);
        DB::table('cloud_company_access')->insert(['tenant_id' => $o->tenant_id, 'state' => 'suspended', 'revision' => 1, 'cloud_user_id' => $cloud->id, 'updated_at' => now()]);
        $this->denied(403, fn () => $s->request($employee, $this->proposal($u, 'enroll')));
        $this->denied(403, fn () => $s->decide($admin, $this->approval($q)));
        $this->denied(403, fn () => $s->complete($employee, ['id' => $p['id'], 'claim_secret' => $p['claim_secret'], 'current_password' => self::PASS, 'pin' => '918273', 'method' => 'totp']));
        $this->assertSame($approved, $s->decide($admin, $a));
        $this->assertCount(2, $s->listing($admin));
        $this->assertNull($u->fresh()->pin_hash);
    }

    public function test_request_audit_does_not_impersonate_the_employee_before_verification(): void
    {
        [$o, $u, $admin, $employee] = $this->fixture();
        app(LocalEnrollment::class)->request($employee, $this->proposal($u, 'pin'));
        $event = DB::table('audit_logs')->where('tenant_id', $o->tenant_id)->where('action', 'local.enrollment.requested')->firstOrFail();
        $this->assertNull($event->actor_id);
        $metadata = json_decode($event->metadata, true);
        $this->assertFalse($metadata['identity_verified']);
        $this->assertSame($u->id, $metadata['employee_id']);
        $this->assertNotEmpty($metadata['device_link_id']);
    }

    public function test_legacy_admin_password_assignment_is_not_an_alternative_local_recovery_path(): void
    {
        [$o, $u, $admin, $employee] = $this->fixture();
        $before = $u->password;
        $this->denied(403, fn () => app(ManageEmployee::class)->execute($o, ['action' => 'password', 'password' => 'Administrator-Known-9123!'], $u, true));
        $this->assertSame($before, $u->fresh()->password);
        $this->assertSame(0, DB::table('local_identity_enrollments')->where('tenant_id', $o->tenant_id)->count());
    }
}
