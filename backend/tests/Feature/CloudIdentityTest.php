<?php

namespace Tests\Feature;

use App\Domains\Identity\RegisterCompany;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CloudIdentityTest extends TestCase
{
    use RefreshDatabase;

    private array $cookies = [];

    private ?string $csrf = null;

    private function capture($response): void
    {
        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = $cookie->getValue();
            if ($cookie->getName() === 'NEXORA-CLOUD-XSRF') {
                $this->csrf = $cookie->getValue();
            }
        }
    }

    private function sendCloud(string $method, string $path, array $data = [])
    {
        $response = $this->withCredentials()->withUnencryptedCookies($this->cookies)->json($method, '/api/v1/cloud/'.$path, $data, ['Origin' => 'http://127.0.0.1:5173', ...($this->csrf ? ['X-XSRF-TOKEN' => $this->csrf] : [])]);
        $this->capture($response);

        return $response;
    }

    private function user(string $role = 'owner'): CloudUser
    {
        return CloudUser::create(['name' => 'Cloud account', 'email' => 'cloud@example.test', 'password' => 'CloudSegura123!', 'role' => $role, 'is_active' => true]);
    }

    private function login(): void
    {
        $this->sendCloud('GET', 'csrf')->assertNoContent();
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!'])->assertOk();
    }

    public function test_cloud_session_cookie_csrf_roles_and_logout_are_independent_of_restaurant_identity(): void
    {
        config(['session.driver' => 'database']);
        $this->user();
        $password = 'Restaurante123!';
        $registered = $this->withHeader('Origin', 'http://127.0.0.1:5173')->postJson('/api/v1/auth/register', ['company_name' => 'Restaurant', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Owner restaurante', 'email' => 'owner@example.test', 'password' => $password, 'password_confirmation' => $password])->assertCreated();
        $this->capture($registered);
        $this->sendCloud('GET', 'me')->assertUnauthorized();
        $this->login();
        $this->sendCloud('GET', 'me')->assertOk()->assertJsonPath('data.role', 'owner')->assertJsonMissingPath('data.password');
        $business = $this->withUnencryptedCookies($this->cookies)->getJson('/api/v1/auth/me', ['Origin' => 'http://127.0.0.1:5173'])->assertOk();
        $this->assertSame('Owner restaurante', $business->json('user.name'));
        $this->sendCloud('POST', 'logout')->assertNoContent();
        $this->sendCloud('GET', 'me')->assertUnauthorized();
        $this->withUnencryptedCookies($this->cookies)->getJson('/api/v1/auth/me', ['Origin' => 'http://127.0.0.1:5173'])->assertOk();
        $this->assertDatabaseCount('cloud_users', 1);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame('sanctum', config('auth.defaults.guard'));
        $this->assertSame('sessions', config('session.table'));
    }

    public function test_cloud_rejects_missing_csrf_and_failed_credentials_and_role_forgery(): void
    {
        $this->user('operator');
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!'])->assertStatus(419);
        $this->sendCloud('GET', 'csrf')->assertNoContent();
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'wrong'])->assertUnprocessable();
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!', 'role' => 'owner', 'tenant_id' => 1])->assertOk()->assertJsonPath('data.role', 'operator');
        $this->sendCloud('GET', 'audit')->assertForbidden();
        $this->assertDatabaseHas('cloud_audit_logs', ['action' => 'cloud.authorization.denied']);
        $this->withUnencryptedCookies($this->cookies)->getJson('/api/v1/auth/me', ['Origin' => 'http://127.0.0.1:5173'])->assertUnauthorized();
    }

    public function test_cloud_sessions_expose_only_hashes_and_current_revocation_does_not_leave_access(): void
    {
        $this->user();
        $this->login();
        $this->sendCloud('GET', 'audit')->assertOk()->assertJsonPath('meta.per_page', 20)->assertJsonPath('data.0.action', 'cloud.auth.login');
        $sessions = $this->sendCloud('GET', 'sessions')->assertOk()->json('data');
        $this->assertCount(1, $sessions);
        $this->assertTrue($sessions[0]['current']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $sessions[0]['reference']);
        $this->sendCloud('DELETE', 'sessions', ['reference' => str_repeat('a', 64), 'reason' => 'No es propia'])->assertNotFound();
        $this->sendCloud('DELETE', 'sessions', ['reference' => $sessions[0]['reference'], 'reason' => 'Salida de este dispositivo'])->assertNoContent();
        $this->sendCloud('GET', 'me')->assertUnauthorized();
    }

    public function test_cloud_audit_failure_prevents_login_and_auth_version_revokes_existing_access(): void
    {
        $user = $this->user();
        $this->sendCloud('GET', 'csrf');
        $fail = true;
        CloudAuditLog::creating(function ($row) use (&$fail) {
            if ($fail && $row->action === 'cloud.auth.login') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!'])->assertServerError();
        $fail = false;
        $this->sendCloud('GET', 'me')->assertUnauthorized();
        $this->login();
        $user->increment('auth_version');
        $this->sendCloud('GET', 'me')->assertUnauthorized();
    }

    public function test_cloud_login_is_rate_limited_and_inactive_accounts_cannot_sign_in(): void
    {
        $user = $this->user();
        $user->update(['is_active' => false]);
        $this->sendCloud('GET', 'csrf');
        for ($i = 0; $i < 5; $i++) {
            $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!'])->assertUnprocessable();
        }
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!'])->assertStatus(429);
        $this->sendCloud('GET', 'me')->assertUnauthorized();
    }

    private function restaurant(string $email, string $name)
    {
        return app(RegisterCompany::class)->execute(['company_name' => $name, 'business_type' => 'restaurant', 'branch_name' => 'Principal de '.$name, 'name' => 'Administrador '.$name, 'email' => $email, 'password' => 'Restaurante123!']);
    }

    public function test_cloud_company_directory_reuses_real_tenants_and_exposes_only_authorized_metadata(): void
    {
        $a = $this->restaurant('company-a@example.test', 'Empresa_100%');
        $b = $this->restaurant('company-b@example.test', 'EmpresaX100a');
        $this->user();
        $this->login();
        $counts = [Tenant::count(), User::count(), DB::table('branches')->count()];
        $this->sendCloud('GET', 'companies?search='.urlencode('_100%'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->tenant_id)->assertJsonPath('data.0.branches_count', 1)->assertJsonPath('data.0.owners.0.email', 'company-a@example.test')->assertJsonMissingPath('data.0.owners.0.password')->assertJsonMissingPath('data.0.orders');
        $this->sendCloud('GET', 'companies/'.$b->tenant_id)->assertOk()->assertJsonPath('data.name', 'EmpresaX100a')->assertJsonPath('data.branches.0.name', 'Principal de EmpresaX100a')->assertJsonPath('data.owners.0.name', 'Administrador EmpresaX100a')->assertJsonMissingPath('data.owners.0.pin_hash');
        $this->sendCloud('GET', 'companies?status=other')->assertOk()->assertJsonCount(0, 'data');
        $this->sendCloud('GET', 'companies?search='.str_repeat('a', 101))->assertUnprocessable();
        $this->assertSame($counts, [Tenant::count(), User::count(), DB::table('branches')->count()]);
        $this->assertDatabaseHas('cloud_audit_logs', ['action' => 'cloud.company.viewed']);
        $this->withUnencryptedCookies($this->cookies)->getJson('/api/v1/auth/me', ['Origin' => 'http://127.0.0.1:5173'])->assertUnauthorized();
    }

    public function test_cloud_company_directory_cannot_be_read_by_an_operator_or_restaurant_owner(): void
    {
        $owner = $this->restaurant('company-protected@example.test', 'Privada');
        $this->sendCloud('GET', 'companies')->assertUnauthorized();
        $this->user('operator');
        $this->login();
        $this->sendCloud('GET', 'companies')->assertForbidden();
        $this->sendCloud('GET', 'companies/'.$owner->tenant_id)->assertForbidden();
        $this->assertDatabaseCount('tenants', 1);
    }

    public function test_cloud_company_creation_is_atomic_idempotent_and_never_authenticates_the_restaurant(): void
    {
        $this->user();
        $this->login();
        $payload = ['operation_id' => (string) Str::uuid(), 'confirmed' => true, 'reason' => 'Alta autorizada', 'company_name' => 'Nueva pizzeria', 'business_type' => 'pizzeria', 'branch_name' => 'Principal', 'name' => 'Propietario local', 'email' => ' NEW@example.test ', 'password' => 'SeguraEmpresa123!', 'password_confirmation' => 'SeguraEmpresa123!'];
        $first = $this->sendCloud('POST', 'companies', $payload)->assertCreated()->json('data.id');
        $this->sendCloud('POST', 'companies', $payload)->assertCreated()->assertJsonPath('data.id', $first);
        $this->assertDatabaseCount('tenants', 1);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('branches', 1);
        $owner = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertTrue(Hash::check($payload['password'], $owner->password));
        $this->assertTrue((bool) Role::withoutGlobalScopes()->where('tenant_id', $owner->tenant_id)->findOrFail($owner->role_id)->is_owner);
        $receipt = CloudAuditLog::where('action', 'cloud.company.created')->firstOrFail();
        $this->assertStringNotContainsString($payload['password'], json_encode($receipt->context));
        $this->sendCloud('POST', 'companies', [...$payload, 'company_name' => 'Otro nombre'])->assertConflict();
        $this->sendCloud('POST', 'companies', [...$payload, 'operation_id' => (string) Str::uuid(), 'tenant_id' => $first])->assertUnprocessable();
        $this->withUnencryptedCookies($this->cookies)->getJson('/api/v1/auth/me', ['Origin' => 'http://127.0.0.1:5173'])->assertUnauthorized();
        $this->assertDatabaseCount('cloud_users', 1);
    }

    public function test_cloud_company_creation_rejects_operators_and_rolls_back_when_audit_fails(): void
    {
        $actor = $this->user('operator');
        $this->login();
        $this->sendCloud('POST', 'companies', [])->assertForbidden();
        $actor->update(['role' => 'owner']);
        $payload = ['operation_id' => (string) Str::uuid(), 'confirmed' => true, 'reason' => 'Alta autorizada', 'company_name' => 'Rollback', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Owner', 'email' => 'rollback@example.test', 'password' => 'SeguraEmpresa123!', 'password_confirmation' => 'SeguraEmpresa123!'];
        $this->sendCloud('POST', 'companies', [...$payload, 'confirmed' => false])->assertUnprocessable();
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.company.created') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', 'companies', $payload)->assertServerError();
        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('branches', 0);
    }

    public function test_cloud_metadata_edits_check_snapshot_replay_permissions_and_protected_fields(): void
    {
        $owner = $this->restaurant('edit@example.test', 'Original');
        $this->user();
        $this->login();
        $id = $owner->tenant_id;
        $revision = $this->sendCloud('GET', 'companies/'.$id)->assertOk()->json('data.revision');
        $data = ['operation_id' => (string) Str::uuid(), 'expected_revision' => $revision, 'name' => 'Editada', 'business_type' => 'pizzeria', 'reason' => 'Nombre actualizado', 'confirmed' => true];
        $this->sendCloud('PATCH', 'companies/'.$id, $data)->assertOk();
        $this->sendCloud('PATCH', 'companies/'.$id, $data)->assertOk();
        $this->assertSame(1, CloudAuditLog::where('action', 'cloud.company.updated')->count());
        $this->sendCloud('PATCH', 'companies/'.$id, [...$data, 'name' => 'Distinta'])->assertConflict();
        $this->sendCloud('PATCH', 'companies/'.$id, [...$data, 'operation_id' => (string) Str::uuid()])->assertConflict();
        $this->sendCloud('PATCH', 'companies/'.$id, [...$data, 'status' => 'suspended'])->assertUnprocessable();
        $this->sendCloud('PATCH', 'companies/'.$id, [...$data, 'currency' => 'USD'])->assertUnprocessable();
        $this->assertDatabaseHas('tenants', ['id' => $id, 'name' => 'Editada', 'status' => 'active', 'currency' => 'COP']);
        $this->assertDatabaseCount('users', 1);
        $this->sendCloud('GET', 'companies/'.$id)->assertOk()->assertJsonPath('data.business_type', 'pizzeria');
        $this->assertNotSame($revision, $this->sendCloud('GET', 'companies/'.$id)->json('data.revision'));
        $this->sendCloud('PATCH', 'companies/999999', $data)->assertNotFound();
    }

    public function test_cloud_metadata_edits_roll_back_on_audit_failure_and_deny_operators(): void
    {
        $owner = $this->restaurant('edit-rollback@example.test', 'Intacta');
        $actor = $this->user('operator');
        $this->login();
        $id = $owner->tenant_id;
        $this->sendCloud('PATCH', 'companies/'.$id, [])->assertForbidden();
        $actor->update(['role' => 'owner']);
        $revision = $this->sendCloud('GET', 'companies/'.$id)->assertOk()->json('data.revision');
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.company.updated') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('PATCH', 'companies/'.$id, ['operation_id' => (string) Str::uuid(), 'expected_revision' => $revision, 'name' => 'No persistir', 'business_type' => 'bar', 'reason' => 'Prueba atomica', 'confirmed' => true])->assertServerError();
        $this->assertDatabaseHas('tenants', ['id' => $id, 'name' => 'Intacta', 'business_type' => 'restaurant']);
    }

    public function test_cloud_company_history_is_paginated_scoped_and_excludes_private_audit_context(): void
    {
        $a = $this->restaurant('history-a@example.test', 'Historia A');
        $b = $this->restaurant('history-b@example.test', 'Historia B');
        $actor = $this->user();
        $this->login();
        foreach (range(1, 21) as $n) {
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.company.updated', 'context' => ['tenant_id' => $a->tenant_id, 'reason' => 'Cambio '.$n, 'before' => ['name' => 'Anterior', 'password' => 'hidden'], 'after' => ['name' => 'Actual', 'business_type' => 'pizzeria', 'secret' => 'hidden'], 'fingerprint' => 'private-fingerprint', 'password' => 'hidden'], 'created_at' => now()]);
        }
        CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.company.updated', 'context' => ['tenant_id' => $b->tenant_id, 'reason' => 'Otra empresa'], 'created_at' => now()]);
        CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.company.viewed', 'context' => ['tenant_id' => $a->tenant_id], 'created_at' => now()]);
        $result = $this->sendCloud('GET', 'companies/'.$a->tenant_id.'/history')->assertOk()->assertJsonPath('meta.total', 21)->assertJsonCount(20, 'data')->assertJsonPath('data.0.reason', 'Cambio 21')->assertJsonPath('data.0.actor_name_current', 'Cloud account');
        $this->assertStringNotContainsString('hidden', $result->getContent());
        $this->assertStringNotContainsString('private-fingerprint', $result->getContent());
        $this->assertStringNotContainsString('Otra empresa', $result->getContent());
        $this->sendCloud('GET', 'companies/'.$a->tenant_id.'/history?page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->sendCloud('GET', 'companies/'.$b->tenant_id.'/history?page=0')->assertUnprocessable();
        $this->sendCloud('GET', 'companies/999999/history')->assertNotFound();
        $actor->update(['role' => 'auditor']);
        $this->sendCloud('GET', 'companies/'.$a->tenant_id.'/history')->assertForbidden();
        $this->assertDatabaseCount('tenants', 2);
    }

    public function test_cloud_bootstrap_command_hashes_password_without_elevating_tenant_users(): void
    {
        $this->artisan('cloud:create-owner', ['email' => 'bootstrap@example.test', '--name' => 'Propietario Cloud'])->expectsQuestion('Contrasena nueva de plataforma', 'BootstrapSegura123!')->expectsQuestion('Repite la contrasena', 'BootstrapSegura123!')->assertSuccessful();
        $user = CloudUser::where('email', 'bootstrap@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('BootstrapSegura123!', $user->password));
        $this->assertSame('owner', $user->role);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseHas('cloud_audit_logs', ['action' => 'cloud.owner.bootstrapped']);
    }
}
