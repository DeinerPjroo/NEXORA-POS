<?php

namespace Tests\Feature;

use App\Domains\Cash\DefaultRegister;
use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Cloud\CloudLicense;
use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Cloud\CommercialWebsite;
use App\Domains\Cloud\CompanyAccess;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Sales\PaymentMethodPolicy;
use App\Domains\Studio\PosLayoutSchema;
use App\Domains\Tenancy\TenantContext;
use App\Http\Controllers\Cloud\CloudBranchController;
use App\Http\Controllers\CommercialPageController;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\CloudAuditLog;
use App\Models\CloudBillingDocument;
use App\Models\CloudLead;
use App\Models\CloudPlan;
use App\Models\CloudPlanVersion;
use App\Models\CloudSubscription;
use App\Models\CloudSubscriptionEvent;
use App\Models\CloudSubscriptionTransition;
use App\Models\CloudUser;
use App\Models\CloudWebsite;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SupportAttachment;
use App\Models\SupportAuthorization;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CloudIdentityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
    }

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

    public function test_cloud_access_suspension_preserves_login_reads_and_blocks_business_writes_until_reactivated(): void
    {
        config(['session.driver' => 'database']);
        $owner = $this->restaurant('access@example.test', 'Acceso');
        $other = $this->restaurant('access-other@example.test', 'Otra');
        $this->user();
        $this->login();
        $data = ['operation_id' => (string) Str::uuid(), 'revision' => 0, 'state' => 'suspended', 'reason' => 'Suspension manual confirmada', 'confirmed' => true];
        $path = 'companies/'.$owner->tenant_id.'/access';
        $this->sendCloud('POST', $path, $data)->assertOk()->assertJsonPath('data.revision', 1);
        $this->sendCloud('POST', $path, $data)->assertOk();
        $this->sendCloud('POST', $path, [...$data, 'reason' => 'Cambio'])->assertConflict();
        $this->assertSame('active', Tenant::findOrFail($owner->tenant_id)->status);
        $this->assertSame('enabled', CompanyAccess::state($other->tenant_id)['state']);
        $business = $this->withUnencryptedCookies($this->cookies)->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'Restaurante123!'], ['Origin' => 'http://127.0.0.1:5173'])->assertOk();
        $this->capture($business);
        $this->withUnencryptedCookies($this->cookies)->getJson('/api/v1/auth/me', ['Origin' => 'http://127.0.0.1:5173'])->assertOk()->assertJsonPath('commercial_access.state', 'suspended');
        $this->withUnencryptedCookies($this->cookies)->getJson('/api/v1/branches', ['Origin' => 'http://127.0.0.1:5173'])->assertOk();
        $this->withUnencryptedCookies($this->cookies)->postJson('/api/v1/branches', ['name' => 'No crear', 'code' => 'NO'], ['Origin' => 'http://127.0.0.1:5173'])->assertForbidden();
        $this->sendCloud('POST', $path, [...$data, 'operation_id' => (string) Str::uuid(), 'state' => 'enabled'])->assertConflict();
        $this->sendCloud('POST', $path, [...$data, 'operation_id' => (string) Str::uuid(), 'revision' => 1, 'state' => 'enabled'])->assertOk()->assertJsonPath('data.revision', 2);
        $this->withUnencryptedCookies($this->cookies)->postJson('/api/v1/branches', ['name' => 'Nueva autorizada', 'code' => 'SI'], ['Origin' => 'http://127.0.0.1:5173'])->assertCreated();
        $this->assertSame(2, CloudAuditLog::where('action', 'cloud.company.access')->count());
    }

    public function test_cloud_access_suspension_rejects_open_cash_and_audit_failure_rolls_back(): void
    {
        $owner = $this->restaurant('access-cash@example.test', 'Caja');
        $actor = $this->user('operator');
        $this->login();
        $path = 'companies/'.$owner->tenant_id.'/access';
        $data = ['operation_id' => (string) Str::uuid(), 'revision' => 0, 'state' => 'suspended', 'reason' => 'Suspension', 'confirmed' => true];
        $this->sendCloud('POST', $path, $data)->assertForbidden();
        $actor->update(['role' => 'owner']);
        app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $register = CashRegister::firstOrFail();
            CashSession::create(['branch_id' => $register->branch_id, 'cash_register_id' => $register->id, 'opened_by' => $owner->id, 'opened_at' => now(), 'opening_amount' => '0', 'expected_amount' => '0', 'currency' => 'COP', 'status' => 'open', 'revision' => 1]);
        });
        $this->sendCloud('POST', $path, $data)->assertConflict();
        $this->assertDatabaseCount('cloud_company_access', 0);
        // Closing the fixture is not a financial workflow; audit rollback below uses another clean tenant.
        $clean = $this->restaurant('access-clean@example.test', 'Limpia');
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.company.access') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', 'companies/'.$clean->tenant_id.'/access', $data)->assertServerError();
        $this->assertDatabaseCount('cloud_company_access', 0);
    }

    public function test_cloud_access_suspension_rejects_active_orders_and_delivered_unpaid_accounts(): void
    {
        $owner = $this->restaurant('access-order@example.test', 'Pedidos');
        $order = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            return Order::create(['public_id' => (string) Str::uuid(), 'branch_id' => Branch::firstOrFail()->id, 'created_by' => $owner->id, 'channel' => 'takeaway', 'currency' => 'COP', 'subtotal' => '10', 'status' => 'pending']);
        });
        $this->user();
        $this->login();
        $path = 'companies/'.$owner->tenant_id.'/access';
        $data = ['operation_id' => (string) Str::uuid(), 'revision' => 0, 'state' => 'suspended', 'reason' => 'Manual', 'confirmed' => true];
        $this->sendCloud('POST', $path, $data)->assertConflict();
        app(TenantContext::class)->run($owner->tenant_id, function () use ($order, $owner) {
            $order->update(['status' => 'delivered']);
            Sale::create(['branch_id' => $order->branch_id, 'order_id' => $order->id, 'created_by' => $owner->id, 'receipt_number' => 1, 'status' => 'pending', 'currency' => 'COP', 'business_name' => 'Pedidos', 'branch_name' => 'Principal', 'tax_mode' => 'none', 'tax_name' => 'Ninguno', 'tax_rate' => '0', 'catalog_subtotal' => '10', 'subtotal' => '10', 'discount_amount' => '0', 'taxable_base' => '10', 'tax_amount' => '0', 'total' => '10', 'rounding_adjustment' => '0', 'settings_revision' => 1]);
        });
        $this->sendCloud('POST', $path, $data)->assertConflict();
        $this->assertDatabaseCount('cloud_company_access', 0);
        $this->assertDatabaseHas('sales', ['total' => '10']);
    }

    private function profileData(int $admin): array
    {
        return ['operation_id' => (string) Str::uuid(), 'revision' => 0, 'confirmed' => true, 'reason' => 'Datos declarados', 'legal_name' => 'Empresa legal', 'tax_id_type' => 'NIT', 'tax_identifier' => '001234-5', 'contact_name' => 'Contacto', 'contact_email' => 'contact@example.test', 'contact_phone' => '3000000000', 'address' => 'Calle comercial', 'city' => 'Riohacha', 'primary_admin_id' => $admin];
    }

    public function test_cloud_company_profile_is_scoped_revisioned_idempotent_and_does_not_elevate_users(): void
    {
        $owner = $this->restaurant('profile@example.test', 'Perfil');
        $other = $this->restaurant('profile-other@example.test', 'Otra');
        $this->user();
        $this->login();
        $path = 'companies/'.$owner->tenant_id.'/profile';
        $data = $this->profileData($owner->id);
        $this->sendCloud('GET', 'companies/'.$owner->tenant_id)->assertOk()->assertJsonPath('data.profile.revision', 0)->assertJsonPath('data.profile.primary_admin_id', null);
        $this->sendCloud('PUT', $path, [...$data, 'primary_admin_id' => $other->id])->assertUnprocessable();
        $this->sendCloud('PUT', $path, $data)->assertOk();
        $this->sendCloud('PUT', $path, $data)->assertOk();
        $this->assertDatabaseCount('cloud_company_profiles', 1);
        $this->assertSame(1, CloudAuditLog::where('action', 'cloud.company.profile')->count());
        $this->sendCloud('GET', 'companies/'.$owner->tenant_id)->assertOk()->assertJsonPath('data.profile.tax_identifier', '001234-5')->assertJsonPath('data.profile.revision', 1)->assertJsonMissingPath('data.profile.tax_verified');
        $this->sendCloud('GET', 'companies/'.$other->tenant_id)->assertOk()->assertJsonPath('data.profile.legal_name', null);
        $this->sendCloud('PUT', $path, [...$data, 'city' => 'Otra ciudad'])->assertConflict();
        $this->sendCloud('PUT', $path, [...$data, 'operation_id' => (string) Str::uuid()])->assertConflict();
        $owner->forceFill(['is_active' => false])->save();
        $this->sendCloud('PUT', $path, [...$data, 'revision' => 1, 'operation_id' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('cloud_users', 1);
        $this->assertSame($owner->role_id, $owner->fresh()->role_id);
        $this->sendCloud('GET', 'companies/'.$owner->tenant_id.'/history')->assertOk()->assertJsonPath('data.0.after.tax_identifier', '001234-5')->assertJsonMissingPath('data.0.fingerprint');
    }

    public function test_cloud_company_profile_requires_permission_and_rolls_back_on_audit_failure(): void
    {
        $owner = $this->restaurant('profile-rollback@example.test', 'Perfil');
        $actor = $this->user('operator');
        $this->login();
        $path = 'companies/'.$owner->tenant_id.'/profile';
        $data = $this->profileData($owner->id);
        $this->sendCloud('PUT', $path, $data)->assertForbidden();
        $actor->update(['role' => 'owner']);
        $this->sendCloud('PUT', $path, [...$data, 'contact_email' => 'invalid'])->assertUnprocessable();
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.company.profile') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('PUT', $path, $data)->assertServerError();
        $this->assertDatabaseCount('cloud_company_profiles', 0);
    }

    public function test_cloud_branches_reuse_register_creation_and_guard_scopes_revisions_and_replays(): void
    {
        $owner = $this->restaurant('branches-cloud@example.test', 'Sucursales');
        $other = $this->restaurant('branches-other@example.test', 'Otra');
        $this->user();
        $this->login();
        $path = 'companies/'.$owner->tenant_id.'/branches';
        $data = ['operation_id' => (string) Str::uuid(), 'reason' => 'Alta autorizada', 'confirmed' => true, 'name' => 'Norte', 'code' => 'norte', 'address' => 'Calle 1', 'city' => 'Riohacha', 'phone' => '3000000000'];
        $id = $this->sendCloud('POST', $path, $data)->assertCreated()->json('data.id');
        $this->sendCloud('POST', $path, $data)->assertCreated()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('branches', 3);
        $this->assertDatabaseCount('cash_registers', 3);
        $this->assertDatabaseCount('cash_sessions', 0);
        $this->assertDatabaseHas('branches', ['id' => $id, 'tenant_id' => $owner->tenant_id, 'code' => 'NORTE']);
        $this->sendCloud('POST', $path, [...$data, 'operation_id' => (string) Str::uuid()])->assertUnprocessable();
        $branches = $this->sendCloud('GET', 'companies/'.$owner->tenant_id)->assertOk()->json('data.branches');
        $branch = collect($branches)->firstWhere('id', $id);
        $edit = [...$data, 'operation_id' => (string) Str::uuid(), 'expected_revision' => $branch['revision'], 'name' => 'Norte nueva'];
        $this->sendCloud('PATCH', $path.'/'.$id, $edit)->assertOk();
        $this->sendCloud('PATCH', $path.'/'.$id, $edit)->assertOk();
        $this->sendCloud('PATCH', $path.'/'.$id, [...$edit, 'operation_id' => (string) Str::uuid()])->assertConflict();
        $this->sendCloud('PATCH', 'companies/'.$other->tenant_id.'/branches/'.$id, $edit)->assertNotFound();
        $this->sendCloud('PATCH', $path.'/'.$id, [...$edit, 'is_active' => false])->assertUnprocessable();
        $this->assertDatabaseCount('cash_registers', 3);
        $this->assertSame(2, CloudAuditLog::where('action', 'cloud.branch.saved')->count());
        $this->assertDatabaseHas('branches', ['id' => $id, 'name' => 'Norte nueva', 'is_active' => true]);
    }

    public function test_cloud_branch_creation_requires_platform_permission_and_rolls_back_register_on_audit_failure(): void
    {
        $owner = $this->restaurant('branch-rollback@example.test', 'Sucursales');
        $actor = $this->user('operator');
        $this->login();
        $path = 'companies/'.$owner->tenant_id.'/branches';
        $data = ['operation_id' => (string) Str::uuid(), 'reason' => 'Alta', 'confirmed' => true, 'name' => 'Sur', 'code' => 'SUR'];
        $this->sendCloud('POST', $path, $data)->assertForbidden();
        $actor->update(['role' => 'owner']);
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.branch.saved') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', $path, $data)->assertServerError();
        $this->assertDatabaseCount('branches', 1);
        $this->assertDatabaseCount('cash_registers', 1);
        DB::table('cloud_company_access')->insert(['tenant_id' => $owner->tenant_id, 'state' => 'suspended', 'revision' => 1, 'cloud_user_id' => $actor->id, 'updated_at' => now()]);
        $this->sendCloud('POST', $path, $data)->assertForbidden();
    }

    public function test_cloud_branch_state_scopes_pending_work_and_preserves_history_and_replays(): void
    {
        $owner = $this->restaurant('branch-state@example.test', 'Sedes');
        [$branch,$busy] = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $original = Branch::firstOrFail();
            $empty = Branch::create(['name' => 'Vacia', 'code' => 'VACIA']);
            DefaultRegister::create($empty);
            $register = CashRegister::where('branch_id', $original->id)->firstOrFail();
            CashSession::create(['branch_id' => $original->id, 'cash_register_id' => $register->id, 'opened_by' => $owner->id, 'opened_at' => now(), 'opening_amount' => '0', 'expected_amount' => '0', 'currency' => 'COP', 'status' => 'open', 'revision' => 1]);

            return [$empty->refresh(), $original];
        });
        $actor = $this->user();
        $this->login();
        $data = ['operation_id' => (string) Str::uuid(), 'expected_revision' => CloudBranchController::dto($branch)['revision'], 'is_active' => false, 'confirmed' => true, 'reason' => 'Desactivar sede sin pendientes'];
        $path = 'companies/'.$owner->tenant_id.'/branches/'.$branch->id.'/state';
        $this->sendCloud('POST', $path, $data)->assertOk();
        $this->sendCloud('POST', $path, $data)->assertOk();
        $this->assertDatabaseHas('branches', ['id' => $branch->id, 'is_active' => false]);
        $this->assertDatabaseHas('branches', ['id' => $busy->id, 'is_active' => true]);
        $busyData = [...$data, 'operation_id' => (string) Str::uuid(), 'expected_revision' => CloudBranchController::dto($busy)['revision']];
        $this->sendCloud('POST', 'companies/'.$owner->tenant_id.'/branches/'.$busy->id.'/state', $busyData)->assertConflict();
        $this->sendCloud('POST', $path, [...$data, 'operation_id' => (string) Str::uuid(), 'is_active' => true])->assertConflict();
        $revision = CloudBranchController::dto($branch->fresh())['revision'];
        $this->sendCloud('POST', $path, [...$data, 'operation_id' => (string) Str::uuid(), 'expected_revision' => $revision, 'is_active' => true])->assertOk();
        $this->assertDatabaseCount('cash_registers', 2);
        $this->assertDatabaseCount('cash_sessions', 1);
        $this->assertSame(2, CloudAuditLog::where('action', 'cloud.branch.state')->count());
        $actor->update(['role' => 'operator']);
        $this->sendCloud('POST', $path, $data)->assertForbidden();
        $this->actingAs($owner, 'web')->withHeader('Origin', 'http://127.0.0.1:5173')->putJson('/api/v1/branches/'.$busy->id, ['name' => $busy->name, 'code' => $busy->code, 'is_active' => false])->assertConflict();
    }

    public function test_cloud_branch_state_rolls_back_if_audit_fails(): void
    {
        $owner = $this->restaurant('branch-state-rollback@example.test', 'Sedes');
        $branch = Branch::withoutGlobalScopes()->where('tenant_id', $owner->tenant_id)->firstOrFail();
        $this->user();
        $this->login();
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.branch.state') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', 'companies/'.$owner->tenant_id.'/branches/'.$branch->id.'/state', ['operation_id' => (string) Str::uuid(), 'expected_revision' => CloudBranchController::dto($branch)['revision'], 'is_active' => false, 'confirmed' => true, 'reason' => 'Manual'])->assertServerError();
        $this->assertDatabaseHas('branches', ['id' => $branch->id, 'is_active' => true]);
    }

    public function test_cloud_branch_state_rejects_pending_reservations_and_shifts(): void
    {
        $a = $this->restaurant('branch-booked@example.test', 'Reservas');
        $b = $this->restaurant('branch-shift@example.test', 'Turnos');
        $branchA = Branch::withoutGlobalScopes()->where('tenant_id', $a->tenant_id)->firstOrFail();
        $branchB = Branch::withoutGlobalScopes()->where('tenant_id', $b->tenant_id)->firstOrFail();
        DB::table('dining_reservations')->insert(['tenant_id' => $a->tenant_id, 'branch_id' => $branchA->id, 'created_by' => $a->id, 'guest_name' => 'Reserva', 'guest_count' => 2, 'status' => 'booked', 'booking_timezone' => 'America/Bogota', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(), 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        app(TenantContext::class)->run($b->tenant_id, function () use ($b, $branchB) {
            $employee = User::factory()->create(['role_id' => Role::where('name', 'Mesero')->firstOrFail()->id]);
            DB::table('employee_shifts')->insert(['tenant_id' => $b->tenant_id, 'branch_id' => $branchB->id, 'employee_id' => $employee->id, 'actor_id' => $b->id, 'employee_revision' => 1, 'revision' => 1, 'employee_name' => $employee->name, 'timezone' => 'America/Bogota', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(), 'reason' => 'Turno', 'created_at' => now()]);
        });
        $this->user();
        $this->login();
        foreach ([$branchA, $branchB] as $branch) {
            $this->sendCloud('POST', 'companies/'.$branch->tenant_id.'/branches/'.$branch->id.'/state', ['operation_id' => (string) Str::uuid(), 'expected_revision' => CloudBranchController::dto($branch)['revision'], 'is_active' => false, 'confirmed' => true, 'reason' => 'Manual'])->assertConflict();
            $this->assertDatabaseHas('branches', ['id' => $branch->id, 'is_active' => true]);
        }
        $this->assertSame(0, CloudAuditLog::where('action', 'cloud.branch.state')->count());
    }

    public function test_cloud_initial_configuration_reuses_company_rules_and_preserves_registration_defaults(): void
    {
        $this->user();
        $this->login();
        $data = ['operation_id' => (string) Str::uuid(), 'reason' => 'Alta configurada', 'confirmed' => true, 'company_name' => 'Configured', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Owner', 'email' => 'configured@example.test', 'password' => 'SeguraEmpresa123!', 'password_confirmation' => 'SeguraEmpresa123!', 'currency' => 'USD', 'timezone' => 'America/New_York', 'locale' => 'es-CO'];
        $this->sendCloud('POST', 'companies', [...$data, 'timezone' => 'Invalid/Zone'])->assertUnprocessable();
        $this->sendCloud('POST', 'companies', [...$data, 'currency' => 'INVALID'])->assertUnprocessable();
        $id = $this->sendCloud('POST', 'companies', $data)->assertCreated()->json('data.id');
        $this->sendCloud('POST', 'companies', $data)->assertCreated()->assertJsonPath('data.id', $id);
        $this->assertDatabaseHas('tenants', ['id' => $id, 'currency' => 'USD', 'timezone' => 'America/New_York', 'locale' => 'es-CO']);
        $legacy = $this->restaurant('defaults@example.test', 'Defaults');
        $this->assertDatabaseHas('tenants', ['id' => $legacy->tenant_id, 'currency' => 'COP', 'timezone' => 'America/Bogota']);
        $this->assertDatabaseCount('cash_sessions', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_cloud_company_overview_is_scoped_authorized_and_exposes_no_operational_details(): void
    {
        $owner = $this->restaurant('overview@example.test', 'Vista');
        $other = $this->restaurant('overview-other@example.test', 'Otra');
        app(TenantContext::class)->run($other->tenant_id, fn () => Branch::create(['name' => 'Solo ajena', 'code' => 'OTRA']));
        $actor = $this->user('operator');
        $this->login();
        $path = 'companies/'.$owner->tenant_id.'/overview';
        $this->sendCloud('GET', $path)->assertForbidden();
        $actor->update(['role' => 'owner']);
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.counts.branches', 1)->assertJsonPath('data.counts.accounts', 1)->assertJsonPath('data.counts.orders', 0)->assertJsonPath('data.configuration.currency', 'COP')->assertJsonPath('data.configuration.checkout_confirmed', false)->assertJsonPath('data.configuration.primary_admin_active', false)->assertJsonMissingPath('data.payments')->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.revenue');
        $this->sendCloud('GET', 'companies/'.$other->tenant_id.'/overview')->assertOk()->assertJsonPath('data.counts.branches', 2);
        $this->sendCloud('GET', 'companies/999999/overview')->assertNotFound();
        $this->assertDatabaseHas('cloud_audit_logs', ['action' => 'cloud.company.overview']);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    private function planData(): array
    {
        return ['operation_id' => (string) Str::uuid(), 'revision' => 0, 'confirmed' => true, 'reason' => 'Condiciones de borrador', 'name' => 'Plan_100%', 'description' => 'Condiciones configurables', 'currency' => 'COP', 'monthly_price' => null, 'annual_price' => '0', 'trial_days' => 0, 'branch_limit' => null, 'employee_limit' => 5, 'terminal_limit' => 2, 'modules' => ['pos', 'cash'], 'features' => ['Caracteristica declarada'], 'support_level' => 'Por definir', 'display_order' => 1];
    }

    public function test_cloud_plan_drafts_version_conditions_and_preserve_prior_versions_with_exact_prices(): void
    {
        $this->user();
        $this->login();
        $data = $this->planData();
        $result = $this->sendCloud('POST', 'plans', $data)->assertCreated()->assertJsonPath('data.revision', 1)->json('data');
        $this->sendCloud('POST', 'plans', $data)->assertCreated()->assertJsonPath('data.id', $result['id']);
        $this->assertDatabaseCount('cloud_plans', 1);
        $this->assertDatabaseCount('cloud_plan_versions', 1);
        $this->sendCloud('GET', 'plans?search='.urlencode('_100%'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.conditions.monthly_price', null)->assertJsonPath('data.0.conditions.annual_price', '0.00')->assertJsonPath('data.0.conditions.visible', false);
        $edit = [...$data, 'operation_id' => (string) Str::uuid(), 'revision' => 1, 'monthly_price' => '1234.56', 'branch_limit' => 2];
        $this->sendCloud('PUT', 'plans/'.$result['id'], $edit)->assertOk()->assertJsonPath('data.revision', 2);
        $this->sendCloud('PUT', 'plans/'.$result['id'], $edit)->assertOk();
        $this->sendCloud('PUT', 'plans/'.$result['id'], [...$edit, 'monthly_price' => '99'])->assertConflict();
        $this->sendCloud('PUT', 'plans/'.$result['id'], [...$edit, 'operation_id' => (string) Str::uuid()])->assertConflict();
        $this->sendCloud('GET', 'plans/'.$result['id'].'/versions')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.conditions.monthly_price', '1234.56')->assertJsonPath('data.1.conditions.monthly_price', null)->assertJsonPath('data.1.conditions.branch_limit', null);
        $version = CloudPlanVersion::findOrFail($result['version_id']);
        try {
            $version->update(['reason' => 'No permitido']);
            $this->fail('Version mutable');
        } catch (\LogicException) {
            $this->assertSame('Condiciones de borrador', $version->fresh()->reason);
        }
        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_plan_validation_permissions_and_audit_rollback_protect_drafts(): void
    {
        $actor = $this->user('operator');
        $this->login();
        $data = $this->planData();
        $this->sendCloud('GET', 'plans')->assertForbidden();
        $this->sendCloud('POST', 'plans', $data)->assertForbidden();
        $actor->update(['role' => 'owner']);
        $this->sendCloud('POST', 'plans', [...$data, 'monthly_price' => '1.001'])->assertUnprocessable();
        $this->sendCloud('POST', 'plans', [...$data, 'modules' => ['fake']])->assertUnprocessable();
        $this->sendCloud('POST', 'plans', [...$data, 'branch_limit' => 0])->assertUnprocessable();
        $this->sendCloud('POST', 'plans', [...$data, 'state' => 'active'])->assertUnprocessable();
        $this->sendCloud('POST', 'plans', [...$data, 'visible' => true])->assertUnprocessable();
        $this->sendCloud('POST', 'plans', [...$data, 'modules' => ['pos' => 'pos']])->assertUnprocessable();
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.plan.saved') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', 'plans', $data)->assertServerError();
        $this->assertDatabaseCount('cloud_plans', 0);
        $this->assertDatabaseCount('cloud_plan_versions', 0);
    }

    public function test_cloud_plan_lifecycle_versions_states_and_preserves_active_terms_when_editing(): void
    {
        $this->user();
        $this->login();
        $data = [...$this->planData(), 'branch_limit' => 2];
        $root = $this->sendCloud('POST', 'plans', $data)->assertCreated()->json('data');
        $path = 'plans/'.$root['id'].'/state';
        $activate = ['operation_id' => (string) Str::uuid(), 'revision' => 1, 'state' => 'active', 'visible' => true, 'reason' => 'Activar condiciones explicitas', 'confirmed' => true];
        $this->sendCloud('POST', $path, $activate)->assertOk()->assertJsonPath('data.revision', 2);
        $this->sendCloud('POST', $path, $activate)->assertOk();
        $edit = [...$data, 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'monthly_price' => '11.50'];
        $this->sendCloud('PUT', 'plans/'.$root['id'], $edit)->assertOk()->assertJsonPath('data.revision', 3);
        $this->sendCloud('GET', 'plans?search='.urlencode('_100%'))->assertOk()->assertJsonPath('data.0.conditions.state', 'active')->assertJsonPath('data.0.conditions.visible', true);
        $archive = [...$activate, 'operation_id' => (string) Str::uuid(), 'revision' => 3, 'state' => 'archived', 'visible' => false];
        $this->sendCloud('POST', $path, $archive)->assertOk()->assertJsonPath('data.revision', 4);
        $this->sendCloud('POST', $path, $archive)->assertOk();
        $this->sendCloud('PUT', 'plans/'.$root['id'], $edit)->assertOk()->assertJsonPath('data.revision', 3);
        $this->sendCloud('PUT', 'plans/'.$root['id'], [...$edit, 'operation_id' => (string) Str::uuid(), 'revision' => 4])->assertConflict();
        $this->sendCloud('POST', $path, [...$activate, 'operation_id' => (string) Str::uuid(), 'revision' => 4])->assertConflict();
        $this->sendCloud('GET', 'plans/'.$root['id'].'/versions')->assertOk()->assertJsonCount(4, 'data')->assertJsonPath('data.0.conditions.state', 'archived')->assertJsonPath('data.1.conditions.monthly_price', '11.50')->assertJsonPath('data.2.conditions.monthly_price', null)->assertJsonPath('data.2.conditions.state', 'active')->assertJsonPath('data.3.conditions.state', 'draft');
        $this->sendCloud('GET', 'plans?state=archived')->assertOk()->assertJsonCount(1, 'data');
        $this->sendCloud('GET', 'plans?state=active')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('tenants', 0);
    }

    public function test_cloud_plan_activation_requires_explicit_prices_limits_and_rolls_back_audit_failure(): void
    {
        $actor = $this->user();
        $this->login();
        $data = [...$this->planData(), 'monthly_price' => null, 'annual_price' => null];
        $root = $this->sendCloud('POST', 'plans', $data)->assertCreated()->json('data');
        $path = 'plans/'.$root['id'].'/state';
        $state = ['operation_id' => (string) Str::uuid(), 'revision' => 1, 'state' => 'active', 'visible' => false, 'reason' => 'Activar', 'confirmed' => true];
        $this->sendCloud('POST', $path, $state)->assertUnprocessable();
        $edit = [...$data, 'operation_id' => (string) Str::uuid(), 'revision' => 1, 'monthly_price' => '0'];
        $this->sendCloud('PUT', 'plans/'.$root['id'], $edit)->assertOk();
        $this->sendCloud('POST', $path, [...$state, 'revision' => 2])->assertUnprocessable();
        $edit = [...$edit, 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'branch_unlimited' => true];
        $this->sendCloud('PUT', 'plans/'.$root['id'], $edit)->assertOk();
        $this->sendCloud('POST', $path, [...$state, 'state' => 'inactive', 'visible' => true, 'revision' => 3])->assertUnprocessable();
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.plan.state') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', $path, [...$state, 'revision' => 3])->assertServerError();
        $this->assertDatabaseHas('cloud_plans', ['id' => $root['id'], 'revision' => 3]);
        $this->assertDatabaseCount('cloud_plan_versions', 3);
        $actor->update(['role' => 'operator']);
        $this->sendCloud('POST', $path, [...$state, 'revision' => 3])->assertForbidden();
    }

    private function subscriptionPlan(array $overrides = []): array
    {
        $data = [...$this->planData(), 'name' => 'Plan suscripcion', 'currency' => 'USD', 'monthly_price' => '100.10', 'annual_price' => '1000.00', 'trial_days' => 14, 'branch_limit' => 2, ...$overrides];
        $root = $this->sendCloud('POST', 'plans', $data)->assertCreated()->json('data');

        return $this->sendCloud('POST', 'plans/'.$root['id'].'/state', ['operation_id' => (string) Str::uuid(), 'revision' => 1, 'state' => 'active', 'visible' => false, 'reason' => 'Activar', 'confirmed' => true])->assertOk()->json('data');
    }

    private function subscriptionData(array $plan): array
    {
        return ['operation_id' => (string) Str::uuid(), 'plan_id' => $plan['id'], 'plan_version_id' => $plan['version_id'], 'plan_revision' => $plan['revision'], 'cycle' => 'monthly', 'expected_price' => '100.10', 'expected_currency' => 'USD', 'expected_timezone' => 'America/Bogota', 'reason' => 'Asignacion manual', 'observations' => null, 'confirmed' => true];
    }

    public function test_cloud_subscription_fixes_plan_terms_calendar_and_retries_without_charging_or_blocking(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-31 15:00:00', 'America/Bogota'));
        $owner = $this->restaurant('subscription@example.test', 'Empresa');
        $other = $this->restaurant('subscription-other@example.test', 'Otra');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $data = $this->subscriptionData($plan);
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $id = $this->sendCloud('POST', $path, $data)->assertCreated()->json('data.id');
        $this->sendCloud('POST', $path, $data)->assertCreated()->assertJsonPath('data.id', $id);
        $this->sendCloud('POST', $path, [...$data, 'cycle' => 'annual'])->assertConflict();
        $this->sendCloud('POST', $path, [...$data, 'operation_id' => (string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('cloud_subscriptions', 1);
        $this->assertDatabaseCount('cloud_subscription_events', 1);
        $view = $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.amount', '100.10')->assertJsonPath('data.subscription.current.currency', 'USD')->assertJsonPath('data.subscription.current.status', 'active')->assertJsonPath('data.subscription.current.starts_at', '2028-01-31T20:00:00.000000Z')->assertJsonPath('data.subscription.current.ends_at', '2028-02-29T20:00:00.000000Z');
        $edit = [...$this->planData(), 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'currency' => 'USD', 'branch_limit' => 2, 'monthly_price' => '999.99'];
        $this->sendCloud('PUT', 'plans/'.$plan['id'], $edit)->assertOk();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.conditions.monthly_price', '100.10');
        $this->sendCloud('GET', 'companies/'.$other->tenant_id.'/subscription')->assertOk()->assertJsonPath('data.subscription', null);
        $this->travelTo(CarbonImmutable::parse($view->json('data.subscription.current.ends_at')));
        $this->login();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.status', 'expired');
        $this->assertSame('enabled', CompanyAccess::state($owner->tenant_id)['state']);
        $this->assertDatabaseHas('tenants', ['id' => $owner->tenant_id, 'currency' => 'COP', 'status' => 'active']);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_cloud_subscription_permissions_stale_quote_and_audit_failure_are_atomic(): void
    {
        $owner = $this->restaurant('subscription-rollback@example.test', 'Empresa');
        $actor = $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $data = $this->subscriptionData($plan);
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $actor->update(['role' => 'operator']);
        $this->sendCloud('GET', $path)->assertForbidden();
        $this->sendCloud('POST', $path, $data)->assertForbidden();
        $actor->update(['role' => 'owner']);
        $this->sendCloud('POST', $path, [...$data, 'plan_revision' => 1])->assertConflict();
        $this->sendCloud('POST', $path, [...$data, 'expected_price' => '0'])->assertConflict();
        $this->sendCloud('POST', $path, [...$data, 'expected_timezone' => 'UTC'])->assertConflict();
        $this->sendCloud('POST', $path, [...$data, 'starts_at' => '2000-01-01'])->assertUnprocessable();
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.subscription.created') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', $path, $data)->assertServerError();
        $this->assertDatabaseCount('cloud_subscriptions', 0);
        $this->assertDatabaseCount('cloud_subscription_events', 0);
    }

    public function test_cloud_subscription_trial_is_explicit_and_ends_without_converting_to_a_paid_period(): void
    {
        $owner = $this->restaurant('subscription-trial@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $data = [...$this->subscriptionData($plan), 'cycle' => 'trial', 'expected_price' => '0.00'];
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $this->sendCloud('POST', $path, $data)->assertCreated();
        $view = $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.status', 'trialing')->assertJsonPath('data.subscription.current.amount', '0.00');
        $this->travelTo(CarbonImmutable::parse($view->json('data.subscription.current.ends_at')));
        $this->login();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.status', 'expired');
        $this->assertDatabaseCount('cloud_subscription_events', 1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('enabled', CompanyAccess::state($owner->tenant_id)['state']);
    }

    public function test_cloud_subscription_annual_calendar_and_composite_tenant_foreign_key(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-29T12:00:00Z'));
        $owner = $this->restaurant('subscription-annual@example.test', 'Anual');
        $other = $this->restaurant('subscription-fk@example.test', 'Otra');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $this->sendCloud('POST', 'companies/'.$owner->tenant_id.'/subscription', [...$this->subscriptionData($plan), 'cycle' => 'annual', 'expected_price' => '1000.00'])->assertCreated();
        $this->sendCloud('GET', 'companies/'.$owner->tenant_id.'/subscription')->assertOk()->assertJsonPath('data.subscription.current.amount', '1000.00')->assertJsonPath('data.subscription.current.ends_at', '2029-02-28T12:00:00.000000Z');
        $row = CloudSubscriptionEvent::firstOrFail()->getRawOriginal();
        unset($row['id']);
        $row['tenant_id'] = $other->tenant_id;
        $row['revision'] = 2;
        try {
            DB::transaction(fn () => DB::table('cloud_subscription_events')->insert($row));
            $this->fail('La FK permitio mezclar empresas.');
        } catch (QueryException) {
            $this->assertDatabaseCount('cloud_subscription_events', 1);
        }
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

    public function test_cloud_subscription_history_is_scoped_frozen_and_permission_checked(): void
    {
        $owner = $this->restaurant('subscription-history@example.test', 'Empresa');
        $other = $this->restaurant('subscription-history-other@example.test', 'Otra');
        $actor = $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $this->sendCloud('POST', $path, $this->subscriptionData($plan))->assertCreated();
        $edit = [...$this->planData(), 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'currency' => 'USD', 'branch_limit' => 2, 'monthly_price' => '999.99'];
        $this->sendCloud('PUT', 'plans/'.$plan['id'], $edit)->assertOk();
        $this->sendCloud('GET', $path.'/history')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.per_page', 20)->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.amount', '100.10')->assertJsonPath('data.0.conditions.monthly_price', '100.10')->assertJsonPath('data.0.actor_id', $actor->id)->assertJsonPath('data.0.kind', 'assigned')->assertJsonMissingPath('data.0.operation_id')->assertJsonMissingPath('data.0.fingerprint');
        $this->sendCloud('GET', $path.'/history?page=2')->assertOk()->assertJsonCount(0, 'data');
        $this->sendCloud('GET', 'companies/'.$other->tenant_id.'/subscription/history')->assertOk()->assertJsonCount(0, 'data');
        $this->sendCloud('GET', 'companies/999999/subscription/history')->assertNotFound();
        $this->sendCloud('GET', $path.'/history?page=0')->assertUnprocessable();
        $actor->update(['role' => 'operator']);
        $this->sendCloud('GET', $path.'/history')->assertForbidden();
        $this->assertDatabaseCount('cloud_subscription_events', 1);
        $this->assertDatabaseCount('sales', 0);
    }

    private function renewalData(array $plan, int $revision = 1): array
    {
        return ['operation_id' => (string) Str::uuid(), 'revision' => $revision, 'plan_version_id' => $plan['version_id'], 'cycle' => 'monthly', 'expected_price' => '100.10', 'expected_currency' => 'USD', 'expected_timezone' => 'America/Bogota', 'reason' => 'Renovacion manual', 'observations' => null, 'confirmed' => true];
    }

    public function test_cloud_renewal_keeps_current_period_and_frozen_terms_with_exact_replay(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-31T20:00:00Z'));
        $owner = $this->restaurant('renew-early@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $initial = $this->sendCloud('POST', $path, $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $this->sendCloud('PUT', 'plans/'.$plan['id'], [...$this->planData(), 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'currency' => 'USD', 'branch_limit' => 2, 'monthly_price' => '999.99'])->assertOk();
        $data = $this->renewalData($plan);
        $renewal = $this->sendCloud('POST', $path.'/renew', $data)->assertCreated()->json('data.event_id');
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.id', $initial)->assertJsonPath('data.subscription.current.status', 'active')->assertJsonPath('data.subscription.latest.revision', 2)->assertJsonPath('data.subscription.upcoming.id', $renewal)->assertJsonPath('data.subscription.upcoming.amount', '100.10')->assertJsonPath('data.subscription.upcoming.starts_at', '2028-02-29T20:00:00.000000Z')->assertJsonPath('data.subscription.upcoming.ends_at', '2028-03-29T20:00:00.000000Z');
        $this->sendCloud('POST', $path.'/renew', $data)->assertCreated()->assertJsonPath('data.event_id', $renewal);
        $this->sendCloud('POST', $path.'/renew', [...$data, 'operation_id' => (string) Str::uuid()])->assertConflict();
        $this->sendCloud('POST', $path.'/renew', [...$data, 'reason' => 'Otro motivo'])->assertConflict();
        $this->travelTo(CarbonImmutable::parse('2028-02-29T20:00:00Z'));
        $this->login();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.id', $renewal)->assertJsonPath('data.subscription.upcoming', null);
        $this->sendCloud('POST', $path.'/renew', $data)->assertCreated()->assertJsonPath('data.event_id', $renewal);
        $this->assertDatabaseCount('cloud_subscriptions', 1);
        $this->assertDatabaseCount('cloud_subscription_events', 2);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_renewal_of_expired_trial_is_paid_period_from_server_now_without_backdating(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-01T12:00:00Z'));
        $owner = $this->restaurant('renew-expired@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $this->sendCloud('POST', $path, [...$this->subscriptionData($plan), 'cycle' => 'trial', 'expected_price' => '0.00'])->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2028-02-29T12:00:00Z'));
        $this->login();
        $this->sendCloud('POST', $path.'/renew', [...$this->renewalData($plan), 'cycle' => 'trial', 'expected_price' => '0.00'])->assertUnprocessable();
        $this->sendCloud('POST', $path.'/renew', [...$this->renewalData($plan), 'cycle' => 'annual', 'expected_price' => '1000.00'])->assertCreated();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.starts_at', '2028-02-29T12:00:00.000000Z')->assertJsonPath('data.subscription.current.ends_at', '2029-02-28T12:00:00.000000Z')->assertJsonPath('data.subscription.current.amount', '1000.00');
        $this->assertSame('enabled', CompanyAccess::state($owner->tenant_id)['state']);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_renewal_permission_scope_quotes_and_audit_rollback(): void
    {
        $owner = $this->restaurant('renew-check@example.test', 'Empresa');
        $other = $this->restaurant('renew-other@example.test', 'Otra');
        $actor = $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $this->sendCloud('POST', $path, $this->subscriptionData($plan))->assertCreated();
        $data = $this->renewalData($plan);
        $actor->update(['role' => 'operator']);
        $this->sendCloud('POST', $path.'/renew', $data)->assertForbidden();
        $actor->update(['role' => 'owner']);
        $this->sendCloud('POST', 'companies/'.$other->tenant_id.'/subscription/renew', $data)->assertNotFound();
        foreach (['expected_price' => '0.00', 'expected_currency' => 'COP', 'expected_timezone' => 'UTC', 'plan_version_id' => 999999] as $key => $value) {
            $this->sendCloud('POST', $path.'/renew', [...$data, $key => $value])->assertConflict();
        }
        $this->sendCloud('POST', $path.'/renew', [...$data, 'starts_at' => '2000-01-01'])->assertUnprocessable();
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.subscription.renewed') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', $path.'/renew', $data)->assertServerError();
        $this->assertDatabaseCount('cloud_subscriptions', 1);
        $this->assertDatabaseCount('cloud_subscription_events', 1);
        $this->assertDatabaseMissing('cloud_audit_logs', ['action' => 'cloud.subscription.renewed']);
    }

    private function changePlanData(array $source, array $target, int $revision = 1): array
    {
        return [...$this->renewalData($source, $revision), 'target_plan_id' => $target['id'], 'target_plan_revision' => $target['revision'], 'target_plan_version_id' => $target['version_id'], 'reason' => 'Cambio de plan confirmado'];
    }

    public function test_cloud_plan_change_preserves_registered_periods_and_freezes_new_version(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-31T20:00:00Z'));
        $owner = $this->restaurant('plan-change@example.test', 'Empresa');
        $this->user();
        $this->login();
        $source = $this->subscriptionPlan();
        $target = $this->subscriptionPlan();
        $edit = [...$this->planData(), 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'currency' => 'USD', 'branch_limit' => 1, 'monthly_price' => '40.00'];
        $target = $this->sendCloud('PUT', 'plans/'.$target['id'], $edit)->assertOk()->json('data');
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $initial = $this->sendCloud('POST', $path, $this->subscriptionData($source))->assertCreated()->json('data.event_id');
        $queued = $this->sendCloud('POST', $path.'/renew', $this->renewalData($source))->assertCreated()->json('data.event_id');
        $data = [...$this->changePlanData($source, $target, 2), 'expected_price' => '40.00'];
        $changed = $this->sendCloud('POST', $path.'/change-plan', $data)->assertCreated()->json('data.event_id');
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.id', $initial)->assertJsonPath('data.subscription.upcoming.id', $queued)->assertJsonPath('data.subscription.latest.id', $changed)->assertJsonPath('data.subscription.latest.kind', 'plan_changed')->assertJsonPath('data.subscription.latest.starts_at', '2028-03-29T20:00:00.000000Z')->assertJsonPath('data.subscription.latest.amount', '40.00')->assertJsonPath('data.subscription.latest.conditions.branch_limit', 1);
        $this->sendCloud('PUT', 'plans/'.$target['id'], [...$edit, 'operation_id' => (string) Str::uuid(), 'revision' => $target['revision'], 'monthly_price' => '90.00'])->assertOk();
        $this->sendCloud('POST', $path.'/change-plan', $data)->assertCreated()->assertJsonPath('data.event_id', $changed);
        $this->sendCloud('POST', $path.'/change-plan', [...$data, 'reason' => 'Otro motivo'])->assertConflict();
        $this->sendCloud('POST', $path.'/change-plan', [...$data, 'operation_id' => (string) Str::uuid()])->assertConflict();
        $this->travelTo(CarbonImmutable::parse('2028-03-29T20:00:00Z'));
        $this->login();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.id', $changed)->assertJsonPath('data.subscription.current.amount', '40.00');
        $this->sendCloud('POST', $path.'/renew', [...$this->renewalData($target, 3), 'expected_price' => '40.00'])->assertCreated();
        $this->assertDatabaseCount('cloud_subscriptions', 1);
        $this->assertDatabaseCount('cloud_subscription_events', 4);
        $this->assertDatabaseHas('cloud_subscription_events', ['id' => $initial, 'amount' => '100.10']);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_cloud_plan_change_after_expiry_starts_now_and_does_not_convert_old_currency(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $owner = $this->restaurant('plan-change-expired@example.test', 'Empresa');
        $this->user();
        $this->login();
        $source = $this->subscriptionPlan();
        $target = $this->subscriptionPlan();
        $target = $this->sendCloud('PUT', 'plans/'.$target['id'], [...$this->planData(), 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'currency' => 'COP', 'branch_limit' => 5, 'monthly_price' => '200.00'])->assertOk()->json('data');
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $this->sendCloud('POST', $path, $this->subscriptionData($source))->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2028-05-01T12:00:00Z'));
        $this->login();
        $data = [...$this->changePlanData($source, $target), 'expected_price' => '200.00'];
        $this->sendCloud('POST', $path.'/change-plan', $data)->assertConflict();
        $this->sendCloud('POST', $path.'/change-plan', [...$data, 'expected_currency' => 'COP'])->assertCreated();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.starts_at', '2028-05-01T12:00:00.000000Z')->assertJsonPath('data.subscription.current.currency', 'COP')->assertJsonPath('data.subscription.current.amount', '200.00');
        $this->assertDatabaseHas('cloud_subscription_events', ['revision' => 1, 'currency' => 'USD', 'amount' => '100.10']);
        $this->assertSame('enabled', CompanyAccess::state($owner->tenant_id)['state']);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_cloud_plan_change_permissions_versions_quotes_and_audit_are_atomic(): void
    {
        $owner = $this->restaurant('plan-change-check@example.test', 'Empresa');
        $other = $this->restaurant('plan-change-other@example.test', 'Otra');
        $actor = $this->user();
        $this->login();
        $source = $this->subscriptionPlan();
        $target = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $this->sendCloud('POST', $path, $this->subscriptionData($source))->assertCreated();
        $data = $this->changePlanData($source, $target);
        $actor->update(['role' => 'operator']);
        $this->sendCloud('POST', $path.'/change-plan', $data)->assertForbidden();
        $actor->update(['role' => 'owner']);
        $this->sendCloud('POST', 'companies/'.$other->tenant_id.'/subscription/change-plan', $data)->assertNotFound();
        foreach (['revision' => 2, 'target_plan_revision' => 1, 'target_plan_version_id' => $source['version_id'], 'expected_price' => '0.00', 'expected_timezone' => 'UTC'] as $key => $value) {
            $this->sendCloud('POST', $path.'/change-plan', [...$data, $key => $value])->assertConflict();
        }
        $this->sendCloud('POST', $path.'/change-plan', [...$data, 'cycle' => 'trial'])->assertUnprocessable();
        $this->sendCloud('POST', $path.'/change-plan', [...$data, 'starts_at' => '2000-01-01'])->assertUnprocessable();
        $this->sendCloud('POST', $path.'/change-plan', $this->changePlanData($source, $source))->assertUnprocessable();
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.subscription.plan_changed') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', $path.'/change-plan', $data)->assertServerError();
        $this->assertDatabaseCount('cloud_subscription_events', 1);
        $this->assertDatabaseMissing('cloud_audit_logs', ['action' => 'cloud.subscription.plan_changed']);
    }

    private function continuationData(int $revision, string $from = 'enabled', string $to = 'cancelled'): array
    {
        return ['operation_id' => (string) Str::uuid(), 'revision' => $revision, 'expected_state' => $from, 'state' => $to, 'expected_timezone' => 'America/Bogota', 'reason' => 'Cambio de continuidad confirmado', 'confirmed' => true];
    }

    public function test_cloud_continuation_cancellation_preserves_periods_replay_and_shared_revision(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $owner = $this->restaurant('continuation@example.test', 'Empresa');
        $other = $this->restaurant('continuation-other@example.test', 'Otra');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $initial = $this->sendCloud('POST', $path, $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $renew = $this->renewalData($plan);
        $queued = $this->sendCloud('POST', $path.'/renew', $renew)->assertCreated()->json('data.event_id');
        $cancel = $this->continuationData(2);
        $receipt = $this->sendCloud('POST', $path.'/state', $cancel)->assertCreated()->json('data.transition_id');
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.continuation', 'cancelled')->assertJsonPath('data.subscription.revision', 3)->assertJsonPath('data.subscription.current.id', $initial)->assertJsonPath('data.subscription.current.status', 'active')->assertJsonPath('data.subscription.upcoming.id', $queued)->assertJsonPath('data.can_renew', false);
        $this->sendCloud('POST', $path.'/renew', $renew)->assertCreated()->assertJsonPath('data.event_id', $queued);
        $this->sendCloud('POST', $path.'/renew', [...$this->renewalData($plan, 3)])->assertConflict();
        $this->sendCloud('POST', $path.'/change-plan', $this->changePlanData($plan, $plan, 3))->assertConflict();
        $this->sendCloud('POST', $path.'/state', $cancel)->assertCreated()->assertJsonPath('data.transition_id', $receipt);
        $this->sendCloud('POST', $path.'/state', [...$cancel, 'revision' => 3, 'expected_state' => 'cancelled', 'state' => 'enabled'])->assertConflict();
        $this->sendCloud('POST', $path.'/state', $this->continuationData(3, 'cancelled', 'enabled'))->assertCreated();
        $this->sendCloud('POST', $path.'/state', $cancel)->assertCreated()->assertJsonPath('data.transition_id', $receipt);
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.continuation', 'enabled')->assertJsonPath('data.subscription.revision', 4)->assertJsonPath('data.subscription.latest.revision', 2)->assertJsonPath('data.can_renew', true);
        $this->sendCloud('POST', $path.'/renew', $this->renewalData($plan, 2))->assertConflict();
        $this->sendCloud('POST', $path.'/renew', $this->renewalData($plan, 4))->assertCreated();
        $this->sendCloud('GET', $path.'/transitions')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.per_page', 20)->assertJsonPath('data.0.to_state', 'enabled')->assertJsonMissingPath('data.0.amount')->assertJsonMissingPath('data.0.operation_id');
        $this->sendCloud('GET', 'companies/'.$other->tenant_id.'/subscription/transitions')->assertOk()->assertJsonCount(0, 'data');
        $row = CloudSubscriptionTransition::firstOrFail()->getRawOriginal();
        unset($row['id']);
        $row['tenant_id'] = $other->tenant_id;
        $row['revision'] = 6;
        try {
            DB::transaction(fn () => DB::table('cloud_subscription_transitions')->insert($row));
            $this->fail('Se permitio mezclar empresas.');
        } catch (QueryException) {
            $this->assertDatabaseCount('cloud_subscription_transitions', 2);
        }
        $this->assertDatabaseCount('cloud_subscriptions', 1);
        $this->assertDatabaseCount('cloud_subscription_events', 3);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame('enabled', CompanyAccess::state($owner->tenant_id)['state']);
    }

    public function test_cloud_continuation_reactivation_does_not_grant_coverage_or_record_payment(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $owner = $this->restaurant('reactivate-expired@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $this->sendCloud('POST', $path, $this->subscriptionData($plan))->assertCreated();
        $this->sendCloud('POST', $path.'/state', $this->continuationData(1))->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2028-03-01T12:00:00Z'));
        $this->login();
        $this->sendCloud('POST', $path.'/state', $this->continuationData(2, 'cancelled', 'enabled'))->assertCreated();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.current.status', 'expired')->assertJsonPath('data.subscription.current.ends_at', '2028-02-01T12:00:00.000000Z')->assertJsonPath('data.subscription.revision', 3)->assertJsonPath('data.subscription.continuation', 'enabled');
        $this->assertDatabaseCount('cloud_subscription_events', 1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_cloud_continuation_permissions_context_and_audit_rollback(): void
    {
        $owner = $this->restaurant('continuation-acl@example.test', 'Empresa');
        $other = $this->restaurant('continuation-acl-other@example.test', 'Otra');
        $actor = $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $this->sendCloud('POST', $path, $this->subscriptionData($plan))->assertCreated();
        $data = $this->continuationData(1);
        $actor->update(['role' => 'operator']);
        $this->sendCloud('POST', $path.'/state', $data)->assertForbidden();
        $this->sendCloud('GET', $path.'/transitions')->assertForbidden();
        $actor->update(['role' => 'owner']);
        $this->sendCloud('POST', 'companies/'.$other->tenant_id.'/subscription/state', $data)->assertNotFound();
        foreach (['revision' => 2, 'expected_state' => 'cancelled', 'expected_timezone' => 'UTC', 'state' => 'enabled'] as $key => $value) {
            $this->sendCloud('POST', $path.'/state', [...$data, $key => $value])->assertConflict();
        }
        $this->sendCloud('POST', $path.'/state', [...$data, 'created_at' => '2000-01-01'])->assertUnprocessable();
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.subscription.cancelled') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', $path.'/state', $data)->assertServerError();
        $this->assertDatabaseCount('cloud_subscription_transitions', 0);
        $this->assertDatabaseCount('cloud_subscription_events', 1);
        $this->assertDatabaseMissing('cloud_audit_logs', ['action' => 'cloud.subscription.cancelled']);
    }

    private function graceData(int $revision, int $period, int $days = 3): array
    {
        return ['operation_id' => (string) Str::uuid(), 'revision' => $revision, 'source_event_id' => $period, 'days' => $days, 'expected_timezone' => 'America/Bogota', 'reason' => 'Gracia autorizada', 'confirmed' => true];
    }

    public function test_cloud_expired_session_can_obtain_fresh_csrf_even_when_garbage_collection_runs(): void
    {
        config(['session.lottery' => [100, 100]]);
        $this->user();
        $this->login();
        $previous = DB::table('cloud_sessions')->pluck('id')->all();
        $this->sendCloud('GET', 'csrf')->assertNoContent();
        $this->assertSame($previous, DB::table('cloud_sessions')->pluck('id')->all());
        $this->travel(31)->minutes();
        $this->login();
        $this->sendCloud('GET', 'me')->assertOk();
        $this->assertDatabaseCount('cloud_sessions', 1);
        $this->assertNotSame($previous, DB::table('cloud_sessions')->pluck('id')->all());
        $this->assertDatabaseCount('users', 0);
    }

    public function test_cloud_grace_is_non_monetary_expires_and_is_superseded_by_renewal(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $owner = $this->restaurant('grace@example.test', 'Empresa');
        $other = $this->restaurant('grace-other@example.test', 'Otra');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $period = $this->sendCloud('POST', $path, $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $this->travelTo(CarbonImmutable::parse('2028-03-01T12:00:00Z'));
        $this->login();
        $data = $this->graceData(1, $period);
        $id = $this->sendCloud('POST', $path.'/graces', $data)->assertCreated()->json('data.grace_id');
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.revision', 2)->assertJsonPath('data.subscription.current.status', 'expired')->assertJsonPath('data.subscription.current.ends_at', '2028-02-01T12:00:00.000000Z')->assertJsonPath('data.subscription.grace.status', 'active')->assertJsonPath('data.subscription.grace.ends_at', '2028-03-04T12:00:00.000000Z');
        $this->sendCloud('POST', $path.'/graces', $data)->assertCreated()->assertJsonPath('data.grace_id', $id);
        $this->sendCloud('POST', $path.'/graces', [...$data, 'days' => 4])->assertConflict();
        $this->sendCloud('POST', $path.'/graces', $this->graceData(2, $period))->assertConflict();
        $this->travelTo(CarbonImmutable::parse('2028-03-04T12:00:00Z'));
        $this->login();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.grace.status', 'expired');
        $this->sendCloud('POST', $path.'/graces', $this->graceData(2, $period, 2))->assertCreated();
        $this->sendCloud('POST', $path.'/renew', $this->renewalData($plan, 3))->assertCreated();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.grace.status', 'superseded')->assertJsonPath('data.subscription.current.starts_at', '2028-03-04T12:00:00.000000Z')->assertJsonPath('data.subscription.revision', 4);
        $this->sendCloud('GET', $path.'/graces')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.per_page', 20)->assertJsonPath('data.0.status', 'superseded')->assertJsonMissingPath('data.0.amount');
        $this->sendCloud('GET', 'companies/'.$other->tenant_id.'/subscription/graces')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('cloud_subscription_events', 2);
        $this->assertDatabaseCount('cloud_subscription_graces', 2);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_cloud_grace_uses_fresh_timezone_calendar_and_freezes_it_for_replay(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $owner = $this->restaurant('grace-zone@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $period = $this->sendCloud('POST', $path, $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        Tenant::whereKey($owner->tenant_id)->update(['timezone' => 'America/New_York']);
        $this->travelTo(CarbonImmutable::parse('2028-03-11T17:00:00Z'));
        $this->login();
        $data = $this->graceData(1, $period, 1);
        $this->sendCloud('POST', $path.'/graces', $data)->assertConflict();
        $data['expected_timezone'] = 'America/New_York';
        $id = $this->sendCloud('POST', $path.'/graces', $data)->assertCreated()->json('data.grace_id');
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.grace.ends_at', '2028-03-12T16:00:00.000000Z')->assertJsonPath('data.subscription.grace.timezone', 'America/New_York');
        Tenant::whereKey($owner->tenant_id)->update(['timezone' => 'America/Los_Angeles']);
        $this->sendCloud('POST', $path.'/graces', $data)->assertCreated()->assertJsonPath('data.grace_id', $id);
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.grace.timezone', 'America/New_York');
    }

    public function test_cloud_grace_permissions_scope_validation_and_audit_rollback(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $owner = $this->restaurant('grace-acl@example.test', 'Empresa');
        $other = $this->restaurant('grace-acl-other@example.test', 'Otra');
        $actor = $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $period = $this->sendCloud('POST', $path, $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $otherPeriod = $this->sendCloud('POST', 'companies/'.$other->tenant_id.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $data = $this->graceData(1, $period);
        $this->sendCloud('POST', $path.'/graces', $data)->assertConflict();
        $this->travelTo(CarbonImmutable::parse('2028-03-01T12:00:00Z'));
        $this->login();
        $actor->update(['role' => 'operator']);
        $this->sendCloud('POST', $path.'/graces', $data)->assertForbidden();
        $this->sendCloud('GET', $path.'/graces')->assertForbidden();
        $actor->update(['role' => 'owner']);
        $this->sendCloud('POST', $path.'/graces', [...$data, 'source_event_id' => $otherPeriod])->assertConflict();
        foreach ([0, 367, 1.5] as $days) {
            $this->sendCloud('POST', $path.'/graces', [...$data, 'days' => $days])->assertUnprocessable();
        }
        $this->sendCloud('POST', $path.'/graces', [...$data, 'starts_at' => '2000-01-01'])->assertUnprocessable();
        $root = DB::table('cloud_subscriptions')->where('tenant_id', $owner->tenant_id)->first();
        try {
            DB::transaction(fn () => DB::table('cloud_subscription_graces')->insert(['tenant_id' => $owner->tenant_id, 'cloud_subscription_id' => $root->id, 'source_event_id' => $otherPeriod, 'revision' => 2, 'schema_version' => 1, 'granted_days' => 1, 'timezone' => 'America/Bogota', 'starts_at' => now(), 'ends_at' => now()->addDay(), 'reason' => 'Fixture FK', 'created_by' => $actor->id, 'created_at' => now()]));
            $this->fail('Periodo ajeno admitido');
        } catch (QueryException) {
            $this->assertDatabaseCount('cloud_subscription_graces', 0);
        }
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.subscription.grace') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', $path.'/graces', $data)->assertServerError();
        $this->assertDatabaseCount('cloud_subscription_graces', 0);
        $this->assertDatabaseCount('cloud_subscription_events', 2);
    }

    public function test_cloud_grace_respects_continuation_and_shared_revision(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $owner = $this->restaurant('grace-state@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id.'/subscription';
        $period = $this->sendCloud('POST', $path, $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $this->travelTo(CarbonImmutable::parse('2028-03-01T12:00:00Z'));
        $this->login();
        $this->sendCloud('POST', $path.'/state', $this->continuationData(1))->assertCreated();
        $this->sendCloud('POST', $path.'/graces', $this->graceData(2, $period))->assertConflict();
        $this->sendCloud('POST', $path.'/state', $this->continuationData(2, 'cancelled', 'enabled'))->assertCreated();
        $this->sendCloud('POST', $path.'/graces', $this->graceData(3, $period))->assertCreated();
        $this->sendCloud('POST', $path.'/state', $this->continuationData(4))->assertCreated();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.subscription.revision', 5)->assertJsonPath('data.subscription.continuation', 'cancelled')->assertJsonPath('data.subscription.grace.status', 'active');
        $this->assertSame('enabled', CompanyAccess::state($owner->tenant_id)['state']);
    }

    public function test_cloud_license_legacy_permissions_and_tenant_scope_without_invented_rights(): void
    {
        $owner = $this->restaurant('license-legacy@example.test', 'Empresa');
        $other = $this->restaurant('license-other@example.test', 'Otra');
        $actor = $this->user();
        $this->login();
        $path = 'companies/'.$owner->tenant_id.'/license';
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.mode', 'legacy')->assertJsonPath('data.coverage_state', 'legacy_without_contract')->assertJsonPath('data.terms', null)->assertJsonPath('data.contract_id', null)->assertJsonPath('data.operational_restrictions_applied', false);
        $this->sendCloud('GET', 'companies/999999/license')->assertNotFound();
        $actor->update(['role' => 'operator']);
        $this->sendCloud('GET', $path)->assertForbidden();
        $actor->update(['role' => 'owner']);
        $plan = $this->subscriptionPlan();
        $this->sendCloud('POST', 'companies/'.$owner->tenant_id.'/subscription', $this->subscriptionData($plan))->assertCreated();
        $this->sendCloud('GET', 'companies/'.$other->tenant_id.'/license')->assertOk()->assertJsonPath('data.terms', null)->assertJsonPath('data.contract_id', null);
        $this->assertDatabaseCount('cloud_subscriptions', 1);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_license_uses_effective_frozen_version_not_future_or_catalog(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $owner = $this->restaurant('license-version@example.test', 'Empresa');
        $actor = $this->user();
        $this->login();
        $source = $this->subscriptionPlan();
        $target = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id;
        $edit = [...$this->planData(), 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'currency' => 'USD', 'monthly_price' => '40.00', 'branch_limit' => 1, 'employee_limit' => null, 'employee_unlimited' => true, 'terminal_limit' => '3', 'modules' => ['kitchen']];
        $target = $this->sendCloud('PUT', 'plans/'.$target['id'], $edit)->assertOk()->json('data');
        $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($source))->assertCreated();
        $this->sendCloud('POST', $path.'/subscription/change-plan', [...$this->changePlanData($source, $target), 'expected_price' => '40.00'])->assertCreated();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.coverage_state', 'active')->assertJsonPath('data.terms.plan_version_id', $source['version_id'])->assertJsonPath('data.terms.limits.branch.limit', 2)->assertJsonPath('data.terms.modules.0.code', 'pos')->assertJsonMissingPath('data.amount');
        $this->sendCloud('PUT', 'plans/'.$target['id'], [...$edit, 'operation_id' => (string) Str::uuid(), 'revision' => $target['revision'], 'modules' => ['deliveries']])->assertOk();
        $this->sendCloud('POST', $path.'/subscription/state', $this->continuationData(2))->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2028-02-01T12:00:00Z'));
        $this->login();
        DB::table('cloud_company_access')->insert(['tenant_id' => $owner->tenant_id, 'state' => 'suspended', 'revision' => 1, 'cloud_user_id' => $actor->id, 'updated_at' => now()]);
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.coverage_state', 'active')->assertJsonPath('data.continuation', 'cancelled')->assertJsonPath('data.commercial_access_state', 'suspended')->assertJsonPath('data.terms.plan_version_id', $target['version_id'])->assertJsonPath('data.terms.modules.0.code', 'kitchen')->assertJsonPath('data.terms.modules.0.label', 'Nexora Kitchen')->assertJsonPath('data.terms.limits.branch.limit', 1)->assertJsonPath('data.terms.limits.employee.unlimited', true)->assertJsonPath('data.terms.limits.employee.limit', null)->assertJsonPath('data.terms.limits.terminal.limit', 3)->assertJsonPath('data.operational_restrictions_applied', false);
        $this->travelTo(CarbonImmutable::parse('2028-03-01T12:00:00Z'));
        $this->login();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.coverage_state', 'expired')->assertJsonPath('data.terms', null)->assertJsonPath('data.source', null);
        $this->assertSame('suspended', CompanyAccess::state($owner->tenant_id)['state']);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_license_distinguishes_trial_grace_expiry_and_new_period(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $owner = $this->restaurant('license-grace@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', [...$this->subscriptionData($plan), 'cycle' => 'trial', 'expected_price' => '0.00'])->assertCreated()->json('data.event_id');
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.coverage_state', 'trial');
        $this->travelTo(CarbonImmutable::parse('2028-01-15T12:00:00Z'));
        $this->login();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.coverage_state', 'expired')->assertJsonPath('data.terms', null);
        $this->sendCloud('POST', $path.'/subscription/graces', $this->graceData(1, $period, 7))->assertCreated();
        $this->sendCloud('POST', $path.'/subscription/state', $this->continuationData(2))->assertCreated();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.coverage_state', 'grace')->assertJsonPath('data.source.kind', 'grace')->assertJsonPath('data.source.period_id', $period)->assertJsonPath('data.source.ends_at', '2028-01-22T12:00:00.000000Z')->assertJsonPath('data.continuation', 'cancelled');
        $this->travelTo(CarbonImmutable::parse('2028-01-22T12:00:00Z'));
        $this->login();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.coverage_state', 'expired');
        $this->sendCloud('POST', $path.'/subscription/state', $this->continuationData(3, 'cancelled', 'enabled'))->assertCreated();
        $this->sendCloud('POST', $path.'/subscription/renew', $this->renewalData($plan, 4))->assertCreated();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.coverage_state', 'active')->assertJsonPath('data.source.kind', 'period')->assertJsonPath('data.revision', 5);
        $this->assertDatabaseCount('cloud_subscription_events', 2);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_license_preserves_unknown_limits_and_rejects_unknown_schema(): void
    {
        $owner = $this->restaurant('license-schema@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id;
        $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated();
        $row = CloudSubscriptionEvent::firstOrFail()->getAttributes();
        unset($row['id']);
        $row['conditions'] = [...json_decode($row['conditions'], true), 'branch_limit' => null, 'branch_unlimited' => false, 'modules' => ['unimplemented_module']];
        $row['revision'] = 2;
        CloudSubscriptionEvent::create($row);
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.terms.limits.branch.configured', false)->assertJsonPath('data.terms.limits.branch.unlimited', false)->assertJsonPath('data.terms.limits.branch.limit', null)->assertJsonPath('data.terms.modules.0.available_in_application', false);
        $row['revision'] = 3;
        $row['schema_version'] = 2;
        CloudSubscriptionEvent::create($row);
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.coverage_state', 'unsupported_contract')->assertJsonPath('data.terms', null);
    }

    private function exceptionData(int $revision, int $period): array
    {
        return ['operation_id' => (string) Str::uuid(), 'revision' => $revision, 'source_event_id' => $period, 'action' => 'set', 'resource' => 'limit:branch', 'expected_exception_id' => null, 'enabled' => null, 'unlimited' => false, 'limit' => 8, 'expected_timezone' => 'America/Bogota', 'reason' => 'Condicion especial confirmada', 'confirmed' => true];
    }

    public function test_cloud_exception_overrides_withdraws_and_expires_without_changing_plan(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $owner = $this->restaurant('exception@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $data = $this->exceptionData(1, $period);
        $id = $this->sendCloud('POST', $path.'/license/exceptions', $data)->assertCreated()->json('data.exception_id');
        $this->sendCloud('POST', $path.'/license/exceptions', $data)->assertCreated()->assertJsonPath('data.exception_id', $id);
        $this->sendCloud('POST', $path.'/license/exceptions', [...$data, 'limit' => 9])->assertConflict();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.revision', 2)->assertJsonPath('data.terms.limits.branch.limit', 8)->assertJsonPath('data.base_terms.limits.branch.limit', 2)->assertJsonCount(1, 'data.exceptions');
        $module = [...$this->exceptionData(2, $period), 'resource' => 'module:kitchen', 'enabled' => true, 'limit' => null, 'unlimited' => null];
        $this->sendCloud('POST', $path.'/license/exceptions', $module)->assertCreated();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.terms.modules.2.code', 'kitchen')->assertJsonPath('data.terms.modules.2.label', 'Nexora Kitchen');
        $withdraw = [...$this->exceptionData(3, $period), 'action' => 'withdraw', 'expected_exception_id' => $id, 'limit' => null, 'unlimited' => null];
        $this->sendCloud('POST', $path.'/license/exceptions', $withdraw)->assertCreated();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.revision', 4)->assertJsonPath('data.terms.limits.branch.limit', 2)->assertJsonCount(1, 'data.exceptions');
        $this->sendCloud('GET', $path.'/license/exceptions')->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('meta.per_page', 20)->assertJsonPath('data.0.action', 'withdraw')->assertJsonPath('data.0.previous_id', $id)->assertJsonMissingPath('data.0.operation_id');
        $this->sendCloud('POST', $path.'/subscription/renew', $this->renewalData($plan, 4))->assertCreated();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonCount(1, 'data.exceptions');
        $this->travelTo(CarbonImmutable::parse('2028-02-01T12:00:00Z'));
        $this->login();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonCount(0, 'data.exceptions')->assertJsonCount(2, 'data.terms.modules')->assertJsonPath('data.terms.limits.branch.limit', 2);
        $this->assertDatabaseCount('cloud_license_exceptions', 3);
        $this->assertDatabaseCount('cloud_subscription_events', 2);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_exception_follows_grace_window_and_keeps_company_access_separate(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $owner = $this->restaurant('exception-grace@example.test', 'Empresa');
        $actor = $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $this->travelTo(CarbonImmutable::parse('2028-03-01T12:00:00Z'));
        $this->login();
        $this->sendCloud('POST', $path.'/subscription/graces', $this->graceData(1, $period))->assertCreated();
        $data = [...$this->exceptionData(2, $period), 'resource' => 'limit:employee', 'unlimited' => true, 'limit' => null];
        $id = $this->sendCloud('POST', $path.'/license/exceptions', $data)->assertCreated()->json('data.exception_id');
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.source.kind', 'grace')->assertJsonPath('data.terms.limits.employee.unlimited', true)->assertJsonPath('data.base_terms.limits.employee.limit', 5)->assertJsonPath('data.exceptions.0.ends_at', '2028-03-04T12:00:00.000000Z');
        DB::table('cloud_company_access')->insert(['tenant_id' => $owner->tenant_id, 'state' => 'suspended', 'revision' => 1, 'cloud_user_id' => $actor->id, 'updated_at' => now()]);
        $this->sendCloud('POST', $path.'/license/exceptions', $this->exceptionData(3, $period))->assertForbidden();
        $withdraw = [...$data, 'operation_id' => (string) Str::uuid(), 'revision' => 3, 'action' => 'withdraw', 'expected_exception_id' => $id, 'unlimited' => null];
        $this->sendCloud('POST', $path.'/license/exceptions', $withdraw)->assertCreated();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.terms.limits.employee.limit', 5)->assertJsonPath('data.commercial_access_state', 'suspended')->assertJsonPath('data.operational_restrictions_applied', false);
        $this->assertSame('suspended', CompanyAccess::state($owner->tenant_id)['state']);
    }

    public function test_cloud_exception_permissions_validation_scopes_and_audit_rollback(): void
    {
        $owner = $this->restaurant('exception-acl@example.test', 'Empresa');
        $other = $this->restaurant('exception-acl-other@example.test', 'Otra');
        $actor = $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $otherPeriod = $this->sendCloud('POST', 'companies/'.$other->tenant_id.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $data = $this->exceptionData(1, $period);
        $actor->update(['role' => 'operator']);
        $this->sendCloud('POST', $path.'/license/exceptions', $data)->assertForbidden();
        $this->sendCloud('GET', $path.'/license/exceptions')->assertForbidden();
        $actor->update(['role' => 'owner']);
        foreach (['revision' => 2, 'source_event_id' => $otherPeriod, 'expected_exception_id' => 999999, 'expected_timezone' => 'UTC'] as $key => $value) {
            $this->sendCloud('POST', $path.'/license/exceptions', [...$data, $key => $value])->assertConflict();
        }
        $this->sendCloud('POST', $path.'/license/exceptions', [...$data, 'unlimited' => true])->assertUnprocessable();
        $this->sendCloud('POST', $path.'/license/exceptions', [...$data, 'resource' => 'module:kitchen', 'enabled' => true])->assertUnprocessable();
        $this->sendCloud('POST', $path.'/license/exceptions', [...$data, 'resource' => 'module:unknown'])->assertUnprocessable();
        $this->sendCloud('POST', $path.'/license/exceptions', [...$data, 'ends_at' => '2099-01-01'])->assertUnprocessable();
        $foreign = $this->sendCloud('POST', 'companies/'.$other->tenant_id.'/license/exceptions', $this->exceptionData(1, $otherPeriod))->assertCreated()->json('data.exception_id');
        $root = DB::table('cloud_subscriptions')->where('tenant_id', $owner->tenant_id)->first();
        $raw = ['tenant_id' => $owner->tenant_id, 'cloud_subscription_id' => $root->id, 'source_event_id' => $period, 'previous_id' => $foreign, 'revision' => 2, 'schema_version' => 1, 'action' => 'set', 'resource' => 'limit:branch', 'resource_label' => 'Sucursales', 'value' => json_encode(['limit' => 2, 'unlimited' => false]), 'timezone' => 'America/Bogota', 'starts_at' => now(), 'ends_at' => now()->addDay(), 'reason' => 'Fixture FK', 'created_by' => $actor->id, 'created_at' => now()];
        try {
            DB::transaction(fn () => DB::table('cloud_license_exceptions')->insert($raw));
            $this->fail('Anterior ajeno admitido');
        } catch (QueryException) {
            $this->assertDatabaseCount('cloud_license_exceptions', 1);
        }
        $raw['previous_id'] = null;
        $raw['source_event_id'] = $otherPeriod;
        try {
            DB::transaction(fn () => DB::table('cloud_license_exceptions')->insert($raw));
            $this->fail('Periodo ajeno admitido');
        } catch (QueryException) {
            $this->assertDatabaseCount('cloud_license_exceptions', 1);
        }
        CloudAuditLog::creating(function ($row) {
            if ($row->action === 'cloud.license.exception') {
                throw new \RuntimeException('Unavailable');
            }
        });
        $this->sendCloud('POST', $path.'/license/exceptions', $data)->assertServerError();
        $this->assertDatabaseCount('cloud_license_exceptions', 1);
        $this->assertDatabaseCount('cloud_subscription_events', 2);
    }

    public function test_cloud_branch_capacity_limits_expansion_and_preserves_legacy_replays_and_existing_sites(): void
    {
        $owner = $this->restaurant('capacity@example.test', 'Empresa');
        $other = $this->restaurant('capacity-other@example.test', 'Otra');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['pos', 'cash', 'multi_branch']]);
        $path = 'companies/'.$owner->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $data = ['operation_id' => (string) Str::uuid(), 'reason' => 'Alta autorizada', 'confirmed' => true, 'name' => 'Norte', 'code' => 'NORTE'];
        $id = $this->sendCloud('POST', $path.'/branches', $data)->assertCreated()->json('data.id');
        $this->sendCloud('POST', $path.'/branches', $data)->assertCreated()->assertJsonPath('data.id', $id);
        $this->sendCloud('POST', $path.'/branches', [...$data, 'operation_id' => (string) Str::uuid(), 'code' => 'SUR'])->assertConflict();
        $this->sendCloud('POST', 'companies/'.$other->tenant_id.'/branches', [...$data, 'operation_id' => (string) Str::uuid()])->assertCreated();
        $this->sendCloud('POST', $path.'/license/exceptions', [...$this->exceptionData(1, $period), 'limit' => 3])->assertCreated();
        $this->sendCloud('POST', $path.'/branches', [...$data, 'operation_id' => (string) Str::uuid(), 'code' => 'SUR'])->assertCreated();
        $this->assertSame(3, DB::table('branches')->where('tenant_id', $owner->tenant_id)->where('is_active', true)->count());
        $this->assertDatabaseCount('cash_registers', 5);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_branch_capacity_guards_business_create_and_reactivation_but_not_edits_or_deactivation(): void
    {
        $owner = $this->restaurant('capacity-business@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['pos', 'cash', 'multi_branch']]);
        $this->sendCloud('POST', 'companies/'.$owner->tenant_id.'/subscription', $this->subscriptionData($plan))->assertCreated();
        $this->actingAs($owner, 'web')->withHeader('Origin', 'http://127.0.0.1:5174');
        $id = $this->postJson('/api/v1/branches', ['name' => 'Norte', 'code' => 'NORTE'])->assertCreated()->json('id');
        $this->postJson('/api/v1/branches', ['name' => 'Sur', 'code' => 'SUR'])->assertConflict();
        $inactive = $this->postJson('/api/v1/branches', ['name' => 'Inactiva', 'code' => 'OFF', 'is_active' => false])->assertCreated()->json('id');
        $this->putJson('/api/v1/branches/'.$inactive, ['name' => 'Inactiva', 'code' => 'OFF', 'is_active' => true])->assertConflict();
        $this->putJson('/api/v1/branches/'.$id, ['name' => 'Norte editada', 'code' => 'NORTE'])->assertOk();
        $this->putJson('/api/v1/branches/'.$id, ['name' => 'Norte editada', 'code' => 'NORTE', 'is_active' => false])->assertOk();
        $this->putJson('/api/v1/branches/'.$inactive, ['name' => 'Inactiva', 'code' => 'OFF', 'is_active' => true])->assertOk();
        $this->assertSame(2, DB::table('branches')->where('tenant_id', $owner->tenant_id)->where('is_active', true)->count());
        $this->travel(2)->months();
        $this->postJson('/api/v1/branches', ['name' => 'Expirada', 'code' => 'EXP'])->assertConflict();
        $this->getJson('/api/v1/branches')->assertOk();
        $this->putJson('/api/v1/branches/'.$inactive, ['name' => 'Sigue operativa', 'code' => 'OFF'])->assertOk();
    }

    public function test_cloud_employee_capacity_guards_creation_reactivation_and_preserves_credentials_and_existing_access(): void
    {
        $owner = $this->restaurant('employee-cap@example.test', 'Empresa');
        $other = $this->restaurant('employee-cap-other@example.test', 'Otra');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['pos', 'cash', 'employees']]);
        $path = 'companies/'.$owner->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $this->sendCloud('POST', $path.'/license/exceptions', [...$this->exceptionData(1, $period), 'resource' => 'limit:employee', 'limit' => 1])->assertCreated();
        $role = DB::table('roles')->where('tenant_id', $owner->tenant_id)->where('is_owner', false)->value('id');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $data = ['idempotency_key' => (string) Str::uuid(), 'name' => 'Empleado', 'email' => 'seat1@example.test', 'role_id' => $role, 'is_active' => true, 'branch_ids' => [$branch], 'password' => 'EmpleadoSeguro123', 'password_confirmation' => 'EmpleadoSeguro123'];
        $this->actingAs($owner, 'web')->withHeader('Origin', 'http://127.0.0.1:5174');
        $first = $this->postJson('/api/v1/employees', $data)->assertCreated()->json('data');
        $this->postJson('/api/v1/employees', $data)->assertCreated()->assertJsonPath('data.id', $first['id']);
        $this->postJson('/api/v1/employees', [...$data, 'idempotency_key' => (string) Str::uuid(), 'email' => 'seat2@example.test'])->assertConflict();
        $inactive = $this->postJson('/api/v1/employees', [...$data, 'idempotency_key' => (string) Str::uuid(), 'email' => 'seat-off@example.test', 'is_active' => false])->assertCreated()->json('data');
        unset($data['password'], $data['password_confirmation']);
        $update = [...$data, 'idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'email' => $inactive['email']];
        $this->putJson('/api/v1/employees/'.$inactive['id'], $update)->assertConflict();
        $edit = [...$data, 'idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'name' => 'Actualizado'];
        $this->putJson('/api/v1/employees/'.$first['id'], $edit)->assertOk();
        $this->postJson('/api/v1/employees/'.$first['id'].'/security', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'action' => 'revoke'])->assertOk();
        $this->putJson('/api/v1/employees/'.$first['id'], [...$edit, 'idempotency_key' => (string) Str::uuid(), 'revision' => 3, 'is_active' => false])->assertOk();
        $this->putJson('/api/v1/employees/'.$inactive['id'], $update)->assertOk();
        $this->travel(2)->months();
        $this->postJson('/api/v1/employees', [...$data, 'idempotency_key' => (string) Str::uuid(), 'email' => 'expired@example.test', 'password' => 'EmpleadoSeguro123', 'password_confirmation' => 'EmpleadoSeguro123'])->assertConflict();
        $this->putJson('/api/v1/employees/'.$inactive['id'], [...$update, 'idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'name' => 'Sigue activo'])->assertOk();
        $this->getJson('/api/v1/workspace/team')->assertOk();
        $this->assertTrue($owner->fresh()->is_active);
        $this->assertTrue($other->fresh()->is_active);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_studio_entitlement_guards_all_new_changes_preserves_runtime_and_replays(): void
    {
        $owner = $this->restaurant('module-studio@example.test', 'Empresa');
        $other = $this->restaurant('module-legacy@example.test', 'Legado');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $configuration = PosLayoutSchema::defaults();
        $draft = ['idempotency_key' => (string) Str::uuid(), 'revision' => 0, 'configuration' => $configuration];
        $this->actingAs($owner, 'web')->withHeader('Origin', 'http://127.0.0.1:5174');
        $this->postJson('/api/v1/studio/pos/draft', $draft)->assertForbidden();
        $this->getJson('/api/v1/studio/pos/active')->assertOk()->assertJsonPath('data.revision', 0);
        $grant = [...$this->exceptionData(1, $period), 'resource' => 'module:studio', 'enabled' => true, 'limit' => null, 'unlimited' => null];
        $exception = $this->sendCloud('POST', $path.'/license/exceptions', $grant)->assertCreated()->json('data.exception_id');
        $this->actingAs($owner, 'web');
        $this->postJson('/api/v1/studio/pos/draft', $draft)->assertOk()->assertJsonPath('data.revision', 1);
        $publish = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1];
        $this->postJson('/api/v1/studio/pos/publish', $publish)->assertOk()->assertJsonPath('data.revision', 2);
        $version = $this->getJson('/api/v1/studio/pos/versions')->assertOk()->json('data.0.id');
        $this->sendCloud('POST', $path.'/license/exceptions', [...$grant, 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'action' => 'withdraw', 'expected_exception_id' => $exception, 'enabled' => null])->assertCreated();
        $this->actingAs($owner, 'web');
        $this->postJson('/api/v1/studio/pos/publish', $publish)->assertOk()->assertJsonPath('data.revision', 2);
        $this->postJson('/api/v1/studio/pos/draft', [...$draft, 'idempotency_key' => (string) Str::uuid(), 'revision' => 2])->assertForbidden();
        $this->postJson('/api/v1/studio/pos/publish', [...$publish, 'idempotency_key' => (string) Str::uuid(), 'revision' => 2])->assertForbidden();
        foreach (['restore', 'archive'] as $action) {
            $this->postJson('/api/v1/studio/pos/'.$action, ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'version_id' => $version, 'reason' => 'Cambio autorizado'])->assertForbidden();
        }
        $this->postJson('/api/v1/studio/pos/templates', ['idempotency_key' => (string) Str::uuid(), 'action' => 'create', 'name' => 'Plantilla', 'configuration' => $configuration])->assertForbidden();
        $this->postJson('/api/v1/studio/pos/import', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'envelope' => ['format' => 'nexora-studio', 'version' => 1, 'surface' => 'pos', 'configuration' => $configuration]])->assertForbidden();
        $this->putJson('/api/v1/workspace/theme', ['revision' => 1, 'theme' => ['primary' => '#123456', 'secondary' => '#654321', 'mode' => 'light', 'radius' => 'soft']])->assertForbidden();
        $this->getJson('/api/v1/studio/pos/active')->assertOk()->assertJsonPath('data.revision', 2)->assertJsonPath('data.configuration', $configuration);
        $this->getJson('/api/v1/studio/pos')->assertOk()->assertJsonPath('data.revision', 2);
        $this->assertDatabaseCount('studio_layouts', 1);
        $this->assertDatabaseCount('studio_templates', 0);
        $this->assertDatabaseCount('studio_version_archives', 0);
        $this->travel(2)->months();
        $this->postJson('/api/v1/studio/pos/draft', [...$draft, 'idempotency_key' => (string) Str::uuid(), 'revision' => 2])->assertConflict();
        $this->getJson('/api/v1/studio/pos/active')->assertOk()->assertJsonPath('data.revision', 2);
        $this->assertSame('legacy', CloudLicense::forCompany($other->tenant_id)['mode']);
        CloudEntitlements::assertModuleChange($other->tenant_id, 'studio');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_terminal_capacity_counts_registered_active_equipment_not_sessions(): void
    {
        $owner = $this->restaurant('terminal-cap@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $this->sendCloud('POST', $path.'/license/exceptions', [...$this->exceptionData(1, $period), 'resource' => 'limit:terminal', 'limit' => 1])->assertCreated();
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $data = ['idempotency_key' => (string) Str::uuid(), 'name' => 'Caja', 'branch_id' => $branch, 'is_active' => true];
        $this->actingAs($owner, 'web')->withHeader('Origin', 'http://127.0.0.1:5174');
        $id = $this->postJson('/api/v1/pos-terminals', $data)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/pos-terminals', $data)->assertCreated()->assertJsonPath('data.id', $id);
        $this->postJson('/api/v1/pos-terminals', [...$data, 'idempotency_key' => (string) Str::uuid()])->assertConflict();
        $off = $this->postJson('/api/v1/pos-terminals', [...$data, 'idempotency_key' => (string) Str::uuid(), 'is_active' => false])->assertCreated()->json('data.id');
        $change = [...$data, 'idempotency_key' => (string) Str::uuid(), 'revision' => 1];
        $this->putJson('/api/v1/pos-terminals/'.$off, $change)->assertConflict();
        $this->putJson('/api/v1/pos-terminals/'.$id, [...$change, 'idempotency_key' => (string) Str::uuid(), 'is_active' => false])->assertOk();
        $this->putJson('/api/v1/pos-terminals/'.$off, $change)->assertOk();
        $this->travel(2)->months();
        $this->putJson('/api/v1/pos-terminals/'.$off, [...$change, 'idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'name' => 'Nombre actualizado'])->assertOk();
        $this->putJson('/api/v1/pos-terminals/'.$id, [...$change, 'idempotency_key' => (string) Str::uuid(), 'revision' => 2])->assertConflict();
        $this->getJson('/api/v1/pos-terminals')->assertOk()->assertJsonCount(2, 'data');
        $this->assertDatabaseCount('sales', 0);
    }

    private function commercialOperationWork(string $email): array
    {
        $owner = $this->restaurant($email, 'Operaciones');
        $this->actingAs($owner, 'web')->withHeader('Origin', 'http://127.0.0.1:5174');
        $work = app(TenantContext::class)->run($owner->tenant_id, function () {
            $category = Category::create(['name' => 'Menu', 'color' => '#123456']);
            $product = Product::create(['name' => 'Pizza', 'sku' => 'PIZZA', 'category_id' => $category->id, 'sale_price' => '10.00', 'is_active' => true, 'is_available' => true])->refresh();

            return ['branch' => Branch::firstOrFail()->id, 'product' => $product];
        });
        $body = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $work['branch'], 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $work['product']->id, 'quantity' => 1, 'expected_unit_price' => '10.00', 'product_revision' => 1]]];
        $order = $this->postJson('/api/v1/orders', $body)->assertCreated()->json('data');
        $register = $this->getJson('/api/v1/cash/registers')->assertOk()->json('data.0');
        $opening = ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '100', 'currency' => 'COP'];
        $cash = $this->postJson('/api/v1/cash/registers/'.$register['id'].'/open', $opening)->assertCreated()->json('data');
        $this->putJson('/api/v1/sales/settings', ['revision' => 1, 'confirmed' => true, 'tax_mode' => 'none', 'tax_name' => 'Impuesto', 'tax_rate' => '0'])->assertOk();

        return [...$work, 'owner' => $owner, 'body' => $body, 'order' => $order, 'register' => $register, 'opening' => $opening, 'cash' => $cash];
    }

    public function test_cloud_start_controls_preserve_active_cash_collection_close_and_receipts(): void
    {
        $work = $this->commercialOperationWork('commercial-cash@example.test');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$work['owner']->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        foreach (['pos', 'cash'] as $index => $module) {
            $this->sendCloud('POST', $path.'/license/exceptions', [...$this->exceptionData($index + 1, $period), 'resource' => 'module:'.$module, 'enabled' => false, 'limit' => null, 'unlimited' => null])->assertCreated();
        }
        $this->actingAs($work['owner'], 'web');
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('commercial_rights.modules.pos.can_start', false)->assertJsonPath('commercial_access.state', 'enabled');
        $this->postJson('/api/v1/orders', [...$work['body'], 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->postJson('/api/v1/orders', $work['body'])->assertCreated()->assertJsonPath('data.id', $work['order']['id']);
        $this->postJson('/api/v1/cash/registers/'.$work['register']['id'].'/open', $work['opening'])->assertCreated()->assertJsonPath('data.id', $work['cash']['id']);
        $this->postJson('/api/v1/cash/registers', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $work['branch'], 'name' => 'Otra caja', 'code' => 'OTRA'])->assertForbidden();
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['cash']['id'], 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '0', 'expected_total' => '10.00', 'received_amount' => '10.00'])->assertCreated()->json('data');
        $this->assertSame('paid', $sale['status']);
        $this->postJson('/api/v1/cash/sessions/'.$work['cash']['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'counted_amount' => '110', 'closing_note' => 'Cierre autorizado'])->assertOk();
        $this->postJson('/api/v1/cash/registers/'.$work['register']['id'].'/open', [...$work['opening'], 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->getJson('/api/v1/sales/'.$sale['id'])->assertOk();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_cloud_start_controls_keep_existing_table_service_and_reject_new_tables_and_channels(): void
    {
        $work = $this->commercialOperationWork('commercial-dining@example.test');
        $room = $this->postJson('/api/v1/dining-rooms', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $work['branch'], 'name' => 'Salon', 'color' => '#123456', 'is_active' => true])->assertCreated()->json('data');
        $table = $this->postJson('/api/v1/dining-rooms/'.$room['id'].'/tables', ['idempotency_key' => (string) Str::uuid(), 'room_revision' => 1, 'name' => 'Mesa 1', 'shape' => 'square', 'color' => '#123456', 'capacity' => 4, 'is_active' => true])->assertCreated()->json('data');
        $opening = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $work['branch'], 'guest_count' => null, 'waiter_id' => null, 'tables' => [['id' => $table['id'], 'revision' => 1]]];
        $dining = $this->postJson('/api/v1/dining-sessions', $opening)->assertCreated()->json('data');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$work['owner']->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $this->sendCloud('POST', $path.'/license/exceptions', [...$this->exceptionData(1, $period), 'resource' => 'module:pos', 'enabled' => false, 'limit' => null, 'unlimited' => null])->assertCreated();
        $this->actingAs($work['owner'], 'web');
        $this->postJson('/api/v1/dining-sessions', [...$opening, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->postJson('/api/v1/orders', [...$work['body'], 'idempotency_key' => (string) Str::uuid(), 'channel' => 'dine_in', 'dining_session_id' => $dining['id'], 'dining_session_revision' => $dining['revision']])->assertCreated();
        $this->postJson('/api/v1/orders', [...$work['body'], 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->postJson('/api/v1/dining-rooms', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $work['branch'], 'name' => 'Nuevo salon', 'color' => '#123456', 'is_active' => true])->assertForbidden();
        $this->assertDatabaseCount('dining_sessions', 1);
        $this->assertDatabaseCount('orders', 2);
    }

    public function test_cloud_administrative_starts_require_modules_without_hiding_inventory_history(): void
    {
        $owner = $this->restaurant('commercial-admin@example.test', 'Empresa');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$owner->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $data = ['idempotency_key' => (string) Str::uuid(), 'name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'];
        $this->actingAs($owner, 'web')->withHeader('Origin', 'http://127.0.0.1:5174');
        $this->postJson('/api/v1/inventory/items', $data)->assertForbidden();
        $this->postJson('/api/v1/customers', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'name' => 'Cliente', 'phone' => '3001234567'])->assertForbidden();
        $grant = [...$this->exceptionData(1, $period), 'resource' => 'module:inventory', 'enabled' => true, 'limit' => null, 'unlimited' => null];
        $exception = $this->sendCloud('POST', $path.'/license/exceptions', $grant)->assertCreated()->json('data.exception_id');
        $this->actingAs($owner, 'web');
        $id = $this->postJson('/api/v1/inventory/items', $data)->assertCreated()->json('data.id');
        $this->sendCloud('POST', $path.'/license/exceptions', [...$grant, 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'action' => 'withdraw', 'expected_exception_id' => $exception, 'enabled' => null])->assertCreated();
        $this->actingAs($owner, 'web');
        $this->postJson('/api/v1/inventory/items', $data)->assertCreated()->assertJsonPath('data.id', $id);
        $this->postJson('/api/v1/inventory/items', [...$data, 'idempotency_key' => (string) Str::uuid(), 'code' => 'OTRA'])->assertForbidden();
        $this->getJson('/api/v1/inventory?branch_id='.$branch)->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseCount('inventory_items', 1);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_cloud_kitchen_context_blocks_new_unlicensed_dispatch_but_preserves_committed_service(): void
    {
        $work = $this->commercialOperationWork('commercial-kitchen@example.test');
        $station = $this->postJson('/api/v1/kitchen-stations', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $work['branch'], 'name' => 'Cocina', 'color' => '#123456', 'target_minutes' => 10, 'is_active' => true])->assertCreated()->json('data');
        $this->postJson('/api/v1/kitchen-routes', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $work['branch'], 'product_id' => $work['product']->id, 'product_revision' => 1, 'kitchen_station_id' => $station['id'], 'is_active' => true])->assertOk();
        $work['body']['items'][0]['product_revision'] = 2;
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['pos', 'cash', 'pickup']]);
        $path = 'companies/'.$work['owner']->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $this->actingAs($work['owner'], 'web');
        $order = $this->postJson('/api/v1/orders', [...$work['body'], 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
        $dispatch = ['idempotency_key' => (string) Str::uuid(), 'order_revision' => 1];
        $this->postJson('/api/v1/orders/'.$order['id'].'/kitchen-dispatch', $dispatch)->assertForbidden();
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/kitchen-dispatch', [...$dispatch, 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $grant = [...$this->exceptionData(1, $period), 'resource' => 'module:kitchen', 'enabled' => true, 'limit' => null, 'unlimited' => null];
        $exception = $this->sendCloud('POST', $path.'/license/exceptions', $grant)->assertCreated()->json('data.exception_id');
        $this->actingAs($work['owner'], 'web');
        $ticket = $this->postJson('/api/v1/orders/'.$order['id'].'/kitchen-dispatch', $dispatch)->assertCreated()->json('data.tickets.0');
        $committed = $this->postJson('/api/v1/orders', [...$work['body'], 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
        $this->sendCloud('POST', $path.'/license/exceptions', [...$grant, 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'action' => 'withdraw', 'expected_exception_id' => $exception, 'enabled' => null])->assertCreated();
        $this->actingAs($work['owner'], 'web');
        $this->postJson('/api/v1/orders/'.$committed['id'].'/kitchen-dispatch', [...$dispatch, 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $this->postJson('/api/v1/orders/'.$order['id'].'/kitchen-dispatch', $dispatch)->assertCreated();
        $this->postJson('/api/v1/kitchen-tickets/'.$ticket['id'].'/status', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'status' => 'preparing'])->assertOk();
        $new = $this->postJson('/api/v1/orders', [...$work['body'], 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
        $this->postJson('/api/v1/orders/'.$new['id'].'/kitchen-dispatch', [...$dispatch, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->assertDatabaseCount('kitchen_dispatches', 3);
        $this->assertDatabaseCount('kitchen_tickets', 3);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_cloud_reports_require_analytics_without_hiding_operational_history(): void
    {
        $work = $this->commercialOperationWork('commercial-reports@example.test');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $path = 'companies/'.$work['owner']->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $report = '/api/v1/finance/sales/report?from='.now()->toDateString().'&to='.now()->toDateString();
        $this->actingAs($work['owner'], 'web');
        $this->getJson($report)->assertForbidden();
        $this->getJson('/api/v1/orders/'.$work['order']['id'])->assertOk();
        $grant = [...$this->exceptionData(1, $period), 'resource' => 'module:analytics', 'enabled' => true, 'limit' => null, 'unlimited' => null];
        $exception = $this->sendCloud('POST', $path.'/license/exceptions', $grant)->assertCreated()->json('data.exception_id');
        $this->actingAs($work['owner'], 'web');
        $this->getJson($report)->assertOk();
        $this->sendCloud('POST', $path.'/license/exceptions', [...$grant, 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'action' => 'withdraw', 'expected_exception_id' => $exception, 'enabled' => null])->assertCreated();
        $this->actingAs($work['owner'], 'web');
        $this->getJson($report)->assertForbidden();
        $this->getJson('/api/v1/cash/sessions/'.$work['cash']['id'])->assertOk();
        $this->getJson('/api/v1/orders/'.$work['order']['id'])->assertOk();
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_cloud_attendance_preserves_planned_shifts_and_exits_without_allowing_unlicensed_new_entries(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12T08:00:00-05:00'));
        $owner = $this->restaurant('commercial-attendance@example.test', 'Asistencia comercial');
        [$branch, $otherBranch, $employee] = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $branch = Branch::firstOrFail()->id;
            $other = Branch::create(['code' => 'OTRA', 'name' => 'Otra sede', 'is_active' => true])->id;
            $employee = User::forceCreate(['tenant_id' => $owner->tenant_id, 'role_id' => Role::where('name', 'Cocinero')->firstOrFail()->id, 'name' => 'Chef', 'email' => 'commercial-chef@example.test', 'password' => 'EmpleadoSeguro123', 'is_active' => true, 'all_branches' => false, 'employee_revision' => 1]);
            $employee->branches()->syncWithPivotValues([$branch, $other], ['tenant_id' => $owner->tenant_id]);

            return [$branch, $other, $employee];
        });
        $this->actingAs($owner, 'web')->withHeader('Origin', 'http://127.0.0.1:5174');
        $shiftBody = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'employee_id' => $employee->id, 'employee_revision' => 1, 'expected_timezone' => 'America/Bogota', 'starts_at' => '2026-12-12T09:00:00-05:00', 'ends_at' => '2026-12-12T17:00:00-05:00', 'reason' => 'Turno autorizado'];
        $shift = $this->postJson('/api/v1/employee-shifts', $shiftBody)->assertCreated()->json('data');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['pos', 'cash']]);
        $this->sendCloud('POST', 'companies/'.$owner->tenant_id.'/subscription', $this->subscriptionData($plan))->assertCreated();
        $this->actingAs($owner, 'web');
        $body = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'employee_id' => $employee->id, 'employee_revision' => 1, 'expected_timezone' => 'America/Bogota', 'confirmed_present' => true, 'reason' => 'Presencia confirmada'];
        $this->postJson('/api/v1/employee-attendances', $body)->assertForbidden();
        $this->assertDatabaseCount('employee_attendances', 0);
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $this->postJson('/api/v1/employee-shifts', [...$shiftBody, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $scheduled = [...$body, 'employee_shift_id' => $shift['id'], 'shift_revision' => 1];
        $this->postJson('/api/v1/employee-attendances', [...$scheduled, 'branch_id' => $otherBranch])->assertNotFound();
        $this->postJson('/api/v1/employee-attendances', [...$scheduled, 'shift_revision' => 99])->assertConflict();
        $this->postJson('/api/v1/employee-attendances', [...$scheduled, 'employee_shift_id' => 999999])->assertNotFound();
        $entry = $this->postJson('/api/v1/employee-attendances', $scheduled)->assertCreated()->json('data');
        $this->postJson('/api/v1/employee-attendances', $scheduled)->assertCreated()->assertJsonPath('data.id', $entry['id']);
        $leave = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'confirmed_departure' => true, 'reason' => 'Salida confirmada'];
        $this->travelTo(CarbonImmutable::parse('2026-12-12T10:00:00-05:00'));
        $this->postJson('/api/v1/employee-attendances/'.$entry['id'].'/leave', $leave)->assertOk()->assertJsonPath('data.elapsed_seconds', 7200);
        $this->postJson('/api/v1/employee-attendances/'.$entry['id'].'/leave', $leave)->assertOk();
        $this->postJson('/api/v1/employee-attendances', [...$body, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->postJson('/api/v1/employee-attendances', [...$scheduled, 'idempotency_key' => (string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('employee_attendances', 1);
        $this->assertDatabaseCount('employee_attendance_exits', 1);
        $this->assertDatabaseCount('employee_attendance_opens', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    private function priorSupplierWork(bool $includeSecond = false): array
    {
        $owner = $this->restaurant('commercial-payable@example.test', 'Obligaciones previas');
        $this->actingAs($owner, 'web')->withHeader('Origin', 'http://127.0.0.1:5174');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $item = $this->postJson('/api/v1/inventory/items', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->assertCreated()->json('data.id');
        $supplier = $this->postJson('/api/v1/suppliers', ['idempotency_key' => (string) Str::uuid(), 'revision' => 0, 'code' => 'PROV', 'name' => 'Proveedor previo', 'tax_id' => null, 'contact_name' => null, 'email' => null, 'phone' => null, 'address' => null, 'notes' => null, 'is_active' => true, 'reason' => 'Alta autorizada'])->assertCreated()->json('data.id');
        $draft = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'supplier_id' => $supplier, 'supplier_revision' => 1, 'currency' => 'COP', 'reference' => 'PREVIA', 'notes' => null, 'reason' => 'Compra previa', 'items' => [['inventory_item_id' => $item, 'quantity' => '1', 'unit_cost' => '100']], 'expected_base_total' => '100'];
        $order = $this->postJson('/api/v1/purchase-orders', $draft)->assertCreated()->json('data');
        $context = $this->getJson('/api/v1/purchase-orders/'.$order['id'].'/receipt-context')->assertOk()->json('data');
        $line = $context['lines'][0];
        $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/receipts', ['idempotency_key' => (string) Str::uuid(), 'revision' => $context['revision'], 'reference' => 'ENT-01', 'reason' => 'Recepcion previa', 'confirmed_received' => true, 'accept_unassigned_stock' => true, 'items' => [['purchase_order_line_id' => $line['id'], 'quantity' => '1', 'expected_remaining' => $line['remaining_quantity'], 'stock_revision' => $line['stock_revision'], 'expected_stock_quantity' => $line['stock_quantity']]]])->assertCreated();
        $secondOrder = null;
        if ($includeSecond) {
            $originalOrder = $order;
            $order = $this->postJson('/api/v1/purchase-orders', [...$draft, 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
            $context = $this->getJson('/api/v1/purchase-orders/'.$order['id'].'/receipt-context')->assertOk()->json('data');
            $line = $context['lines'][0];
            $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/receipts', ['idempotency_key' => (string) Str::uuid(), 'revision' => $context['revision'], 'reference' => 'ENT-01', 'reason' => 'Recepcion previa', 'confirmed_received' => true, 'accept_unassigned_stock' => true, 'items' => [['purchase_order_line_id' => $line['id'], 'quantity' => '1', 'expected_remaining' => $line['remaining_quantity'], 'stock_revision' => $line['stock_revision'], 'expected_stock_quantity' => $line['stock_quantity']]]])->assertCreated();
            $secondOrder = $order;
            $order = $originalOrder;
        }
        $bank = app(TenantContext::class)->run($owner->tenant_id, fn () => PaymentMethod::create(['code' => 'BANK', 'name' => 'Transferencia', 'kind' => 'non_cash', 'is_active' => true]));
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['inventory']]);
        $this->sendCloud('POST', 'companies/'.$owner->tenant_id.'/subscription', $this->subscriptionData($plan))->assertCreated();
        $this->actingAs($owner, 'web');
        $this->postJson('/api/v1/purchase-orders', [...$draft, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $document = ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'currency' => 'COP', 'expected_timezone' => $context['timezone'], 'document_number' => 'FACTURA-PREVIA', 'document_date' => now()->toDateString(), 'due_on' => now()->addDay()->toDateString(), 'amount' => '100', 'confirmed_document' => true, 'reason' => 'Reconocer obligacion recibida'];

        return compact('owner', 'branch', 'order', 'bank', 'document', 'secondOrder');
    }

    public function test_cloud_prior_received_purchase_can_register_and_settle_document_without_new_commercial_starts(): void
    {
        extract($this->priorSupplierWork());
        $body = $document;
        $url = '/api/v1/purchase-orders/'.$order['id'].'/payable';
        $payable = $this->postJson($url, $body)->assertCreated()->json('data');
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.id', $payable['id']);
        $payment = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'expected_due' => '100', 'currency' => 'COP', 'amount' => '100', 'payment_method_id' => $bank->id, 'method_revision' => 1, 'reference' => 'Pago declarado por operador', 'reason' => 'Liquidar obligacion previa', 'confirmed_payment' => true];
        $payUrl = '/api/v1/supplier-payables/'.$payable['id'].'/payments';
        $paid = $this->postJson($payUrl, $payment)->assertCreated()->assertJsonPath('data.balance_after', '0.0000')->json('data');
        $this->postJson($payUrl, $payment)->assertCreated()->assertJsonPath('data.id', $paid['id']);
        $this->postJson($payUrl, [...$payment, 'idempotency_key' => (string) Str::uuid()])->assertConflict();
        $other = $this->restaurant('other-payable@example.test', 'Otra empresa');
        $this->flushSession();
        $this->actingAs($other);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.id', $other->id);
        $this->postJson($url, $body)->assertNotFound();
        $this->postJson($payUrl, $payment)->assertNotFound();
        $this->assertDatabaseCount('supplier_payables', 1);
        $this->assertDatabaseCount('supplier_payments', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_cloud_supplier_completion_restricts_cash_to_one_document_and_keeps_closed_replay(): void
    {
        extract($this->priorSupplierWork(true));
        $payable = $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/payable', $document)->assertCreated()->json('data');
        $otherPayable = $this->postJson('/api/v1/purchase-orders/'.$secondOrder['id'].'/payable', [...$document, 'idempotency_key' => (string) Str::uuid(), 'document_number' => 'FACTURA-OTRA'])->assertCreated()->json('data');
        $register = DB::table('cash_registers')->where('tenant_id', $owner->tenant_id)->value('id');
        $path = '/api/v1/cash/registers/'.$register.'/open';
        $opening = ['idempotency_key' => (string) Str::uuid(), 'currency' => 'COP', 'opening_amount' => '100'];
        $this->postJson($path, $opening)->assertForbidden();
        $body = [...$opening, 'completion_payable_id' => $payable['id'], 'completion_payable_revision' => 1, 'completion_expected_due' => '100', 'completion_mode' => 'supplier_pay', 'completion_reason' => 'Liquidar proveedor previo', 'completion_confirmed' => true];
        $this->postJson($path, [...$body, 'completion_payable_revision' => 99])->assertConflict();
        $this->postJson($path, [...$body, 'completion_confirmed' => false])->assertUnprocessable();
        $this->postJson($path, [...$body, 'completion_order_id' => 1])->assertUnprocessable();
        $session = $this->postJson($path, $body)->assertCreated()->assertJsonPath('data.completion_payable_id', $payable['id'])->json('data');
        $this->postJson($path, $body)->assertCreated()->assertJsonPath('data.id', $session['id']);
        $this->postJson('/api/v1/cash/sessions/'.$session['id'].'/movements', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'type' => 'income', 'amount' => '1', 'reason' => 'Movimiento no autorizado'])->assertConflict();
        $cash = app(TenantContext::class)->run($owner->tenant_id, fn () => PaymentMethod::where('kind', 'cash')->firstOrFail());
        $payment = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'expected_due' => '100', 'currency' => 'COP', 'amount' => '100', 'payment_method_id' => $cash->id, 'method_revision' => 1, 'cash_session_id' => $session['id'], 'cash_revision' => 1, 'reference' => null, 'reason' => 'Entrega fisica confirmada', 'confirmed_payment' => true];
        $payUrl = '/api/v1/supplier-payables/'.$payable['id'].'/payments';
        $this->postJson('/api/v1/supplier-payables/'.$otherPayable['id'].'/payments', $payment)->assertConflict();
        $this->assertDatabaseCount('cash_movements', 0);
        $paid = $this->postJson($payUrl, $payment)->assertCreated()->assertJsonPath('data.balance_after', '0.0000')->json('data');
        $this->postJson($payUrl, $payment)->assertCreated()->assertJsonPath('data.id', $paid['id']);
        $this->postJson('/api/v1/cash/sessions/'.$session['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'counted_amount' => '0'])->assertOk();
        $this->postJson($path, $body)->assertCreated()->assertJsonPath('data.status', 'closed');
        $this->postJson($path, [...$body, 'idempotency_key' => (string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('cash_sessions', 1);
        $this->assertDatabaseCount('cash_movements', 1);
        $this->assertDatabaseCount('supplier_payments', 1);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_cloud_custody_completion_returns_prior_funds_without_permitting_new_advances(): void
    {
        $work = $this->commercialOperationWork('custody-continuation@example.test');
        $courier = app(TenantContext::class)->run($work['owner']->tenant_id, fn () => User::factory()->create(['role_id' => Role::where('name', 'Repartidor')->firstOrFail()->id, 'all_branches' => true]));
        $url = '/api/v1/deliveries/couriers/'.$courier->id.'/cash';
        $advance = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $work['branch'], 'kind' => 'advance', 'account_revision' => 0, 'expected_balance' => '0', 'amount' => '100', 'cash_session_id' => $work['cash']['id'], 'cash_revision' => 1, 'reason' => 'Fondo previo entregado', 'confirmed_handover' => true];
        $this->postJson($url, $advance)->assertOk();
        $this->postJson('/api/v1/cash/sessions/'.$work['cash']['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'counted_amount' => '0'])->assertOk();
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['inventory']]);
        $this->sendCloud('POST', 'companies/'.$work['owner']->tenant_id.'/subscription', $this->subscriptionData($plan))->assertCreated();
        $this->actingAs($work['owner'], 'web');
        $this->postJson($url, $advance)->assertOk();
        $this->postJson($url, [...$advance, 'idempotency_key' => (string) Str::uuid(), 'account_revision' => 1, 'expected_balance' => '100'])->assertForbidden();
        $snapshotUrl = '/api/v1/cash/completion-custody?branch_id='.$work['branch'].'&kind=courier_return&resource_id='.$courier->id;
        $this->getJson($snapshotUrl)->assertOk()->assertJsonPath('data.pending', '100.0000');
        $opening = ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '0', 'currency' => 'COP', 'completion_custody_kind' => 'courier_return', 'completion_custody_id' => $courier->id, 'completion_custody_revision' => 1, 'completion_expected_pending' => '100', 'completion_mode' => 'courier_return', 'completion_reason' => 'Recibir fondo anterior', 'completion_confirmed' => true];
        $path = '/api/v1/cash/registers/'.$work['register']['id'].'/open';
        $this->postJson($path, [...$opening, 'completion_payable_id' => 1])->assertUnprocessable();
        $cash = $this->postJson($path, $opening)->assertCreated()->json('data');
        $returned = [...$advance, 'idempotency_key' => (string) Str::uuid(), 'kind' => 'return', 'account_revision' => 1, 'expected_balance' => '100', 'cash_session_id' => $cash['id']];
        $this->postJson($url, $returned)->assertOk()->assertJsonPath('data.balance_after', '0.0000');
        $this->postJson($url, $returned)->assertOk();
        $other = $this->restaurant('custody-other-company@example.test', 'Otra empresa');
        $this->flushSession();
        $this->actingAs($other);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.id', $other->id);
        $this->getJson($snapshotUrl)->assertNotFound();
        $this->postJson($path, $opening)->assertNotFound();
        $this->assertDatabaseCount('courier_cash_transfers', 2);
        $this->assertDatabaseCount('cash_movements', 2);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_recovery_completion_receives_only_selected_prior_supplier_payment(): void
    {
        extract($this->priorSupplierWork());
        $payable = $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/payable', $document)->assertCreated()->json('data');
        $register = DB::table('cash_registers')->where('tenant_id', $owner->tenant_id)->value('id');
        $path = '/api/v1/cash/registers/'.$register.'/open';
        $cash = $this->postJson($path, ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '100', 'currency' => 'COP', 'completion_payable_id' => $payable['id'], 'completion_payable_revision' => 1, 'completion_expected_due' => '100', 'completion_mode' => 'supplier_pay', 'completion_reason' => 'Liquidar documento previo', 'completion_confirmed' => true])->assertCreated()->json('data');
        $method = app(TenantContext::class)->run($owner->tenant_id, fn () => PaymentMethod::where('kind', 'cash')->firstOrFail());
        $pay = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'expected_due' => '100', 'currency' => 'COP', 'amount' => '40', 'payment_method_id' => $method->id, 'method_revision' => 1, 'cash_session_id' => $cash['id'], 'cash_revision' => 1, 'reference' => null, 'reason' => 'Pago fisico anterior', 'confirmed_payment' => true];
        $first = $this->postJson('/api/v1/supplier-payables/'.$payable['id'].'/payments', $pay)->assertCreated()->json('data');
        $second = $this->postJson('/api/v1/supplier-payables/'.$payable['id'].'/payments', [...$pay, 'idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'expected_due' => '60', 'amount' => '60', 'cash_revision' => 2])->assertCreated()->json('data');
        $this->postJson('/api/v1/cash/sessions/'.$cash['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 3, 'counted_amount' => '0'])->assertOk();
        $opening = ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '0', 'currency' => 'COP', 'completion_payment_id' => $first['id'], 'completion_payment_revision' => 3, 'completion_expected_recoverable' => '40', 'completion_mode' => 'supplier_recover', 'completion_reason' => 'Recibir devolucion de proveedor', 'completion_confirmed' => true];
        $this->postJson($path, [...$opening, 'completion_payment_revision' => 99])->assertConflict();
        $this->postJson($path, [...$opening, 'completion_payable_id' => $payable['id']])->assertUnprocessable();
        $recoveryCash = $this->postJson($path, $opening)->assertCreated()->assertJsonPath('data.completion_payment_id', $first['id'])->json('data');
        $this->getJson('/api/v1/supplier-payments/'.$second['id'].'/recovery-context')->assertOk()->assertJsonCount(0, 'data.sessions');
        $this->getJson('/api/v1/supplier-payments/'.$first['id'].'/recovery-context')->assertOk()->assertJsonCount(1, 'data.sessions');
        $body = ['idempotency_key' => (string) Str::uuid(), 'revision' => 3, 'expected_due' => '0', 'expected_recoverable' => '40', 'currency' => 'COP', 'amount' => '10', 'cash_session_id' => $recoveryCash['id'], 'cash_revision' => 1, 'reference' => null, 'reason' => 'Dinero recibido fisicamente', 'confirmed_received' => true];
        $this->postJson('/api/v1/supplier-payments/'.$second['id'].'/recoveries', [...$body, 'expected_recoverable' => '60'])->assertConflict();
        $url = '/api/v1/supplier-payments/'.$first['id'].'/recoveries';
        $result = $this->postJson($url, $body)->assertCreated()->json('data');
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.id', $result['id']);
        $this->postJson($url, [...$body, 'idempotency_key' => (string) Str::uuid(), 'revision' => 4, 'expected_recoverable' => '30', 'amount' => '30', 'cash_revision' => 2])->assertCreated();
        $this->postJson('/api/v1/cash/sessions/'.$recoveryCash['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 3, 'counted_amount' => '40'])->assertOk();
        $this->postJson($path, $opening)->assertCreated()->assertJsonPath('data.status', 'closed');
        $this->postJson($path, [...$opening, 'idempotency_key' => (string) Str::uuid(), 'completion_payment_revision' => 5, 'completion_expected_recoverable' => '0'])->assertConflict();
        $this->getJson('/api/v1/supplier-payments/'.$first['id'].'/recovery-context')->assertOk()->assertJsonPath('data.balance.due', '0.0000');
        $other = $this->restaurant('recovery-completion-other@example.test', 'Otra empresa');
        $this->flushSession();
        $this->actingAs($other);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.id', $other->id);
        $this->postJson($path, $opening)->assertNotFound();
        $this->assertDatabaseCount('supplier_payments', 2);
        $this->assertDatabaseCount('supplier_recoveries', 2);
        $this->assertDatabaseCount('cash_movements', 4);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_cloud_license_consolidates_canonical_usage_and_rights_without_creating_a_contract(): void
    {
        $owner = $this->restaurant('license-usage@example.test', 'Consumo');
        $other = $this->restaurant('license-usage-other@example.test', 'Otra');
        app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            Branch::create(['code' => 'INACTIVE', 'name' => 'Inactiva', 'is_active' => false]);
            $role = Role::where('name', 'Mesero')->firstOrFail();
            User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
            User::factory()->create(['role_id' => $role->id, 'is_active' => false]);
            PosTerminal::create(['public_id' => (string) Str::uuid(), 'created_by' => $owner->id, 'branch_id' => Branch::where('is_active', true)->firstOrFail()->id, 'name' => 'Equipo activo', 'is_active' => true, 'revision' => 1]);
            PosTerminal::create(['public_id' => (string) Str::uuid(), 'created_by' => $owner->id, 'branch_id' => Branch::where('is_active', true)->firstOrFail()->id, 'name' => 'Equipo inactivo', 'is_active' => false, 'revision' => 1]);
        });
        $this->user();
        $this->login();
        $path = 'companies/'.$owner->tenant_id.'/license';
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.mode', 'legacy')->assertJsonPath('data.terms', null)->assertJsonPath('data.contract_id', null)->assertJsonPath('data.operational_usage.branch', 1)->assertJsonPath('data.operational_usage.employee', 1)->assertJsonPath('data.operational_usage.terminal', 1)->assertJsonPath('data.effective_access.modules.pos.can_start', true)->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseCount('cloud_subscriptions', 0);
        $plan = $this->subscriptionPlan(['modules' => ['inventory']]);
        $this->sendCloud('POST', 'companies/'.$owner->tenant_id.'/subscription', $this->subscriptionData($plan))->assertCreated();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.effective_access.modules.pos.can_start', false)->assertJsonPath('data.effective_access.modules.inventory.can_start', true)->assertJsonPath('data.operational_usage.employee', 1);
        $this->sendCloud('GET', 'companies/'.$other->tenant_id.'/license')->assertOk()->assertJsonPath('data.operational_usage.employee', 0)->assertJsonPath('data.operational_usage.terminal', 0)->assertJsonPath('data.terms', null);
        $this->travel(2)->months();
        $this->login();
        $this->sendCloud('GET', $path)->assertOk()->assertJsonPath('data.coverage_state', 'expired')->assertJsonPath('data.effective_access.modules.inventory.can_start', false)->assertJsonPath('data.operational_usage.branch', 1);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    private function billingWork(string $email = 'billing@example.test'): array
    {
        $owner = $this->restaurant($email, 'Empresa facturada');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan();
        $period = $this->sendCloud('POST', 'companies/'.$owner->tenant_id.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $body = ['operation_id' => (string) Str::uuid(), 'source_event_id' => $period, 'expected_currency' => 'USD', 'expected_amount' => '100.10', 'concept' => 'Suscripcion mensual Nexora POS', 'due_on' => CarbonImmutable::now('America/Bogota')->addDays(14)->toDateString(), 'observations' => null, 'confirmed' => true];

        return [$owner, $period, $body, 'companies/'.$owner->tenant_id.'/billing'];
    }

    public function test_support_notices_are_individual_monotonic_and_do_not_hide_new_replies(): void
    {
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $owner = $this->restaurant('support-notices@example.test', 'Avisos');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $this->actingAs($owner, 'web');
        $id = $this->postJson('/api/v1/support/tickets', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'subject' => 'Avisos individuales', 'category' => 'technical', 'priority' => 'normal', 'body' => 'Mensaje privado inicial.'])->assertCreated()->json('data.ticket_id');
        $this->getJson('/api/v1/support/notices')->assertOk()->assertJsonPath('total', 0);
        $cloud = $this->user('operator');
        $this->login();
        $first = $this->sendCloud('GET', 'support/notices')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.ticket_id', $id)->assertJsonMissingPath('data.0.body')->assertJsonMissingPath('data.0.attachments')->assertJsonMissingPath('data.0.subject')->json('data.0.event_id');
        $this->sendCloud('POST', 'support/tickets/'.$id.'/read', ['event_id' => $first])->assertOk();
        $this->sendCloud('GET', 'support/notices')->assertOk()->assertJsonPath('total', 0);
        $this->flushSession();
        Auth::forgetGuards();
        $this->actingAs($owner, 'web');
        $second = $this->postJson('/api/v1/support/tickets/'.$id, ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'kind' => 'reply', 'body' => 'Mensaje adicional del restaurante.'])->assertCreated()->json('data.event_id');
        $this->sendCloud('POST', 'support/tickets/'.$id.'/read', ['event_id' => $first])->assertOk()->assertJsonPath('data.last_event_id', $first);
        $this->sendCloud('GET', 'support/notices')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.event_id', $second);
        $this->sendCloud('POST', 'support/tickets/'.$id.'/read', ['event_id' => $second])->assertOk();
        $this->sendCloud('POST', 'support/tickets/'.$id.'/read', ['event_id' => $first])->assertOk()->assertJsonPath('data.last_event_id', $second);
        $this->assertSame(2, CloudAuditLog::where('action', 'cloud.support.notice.read')->where('cloud_user_id', $cloud->id)->count());
        $other = CloudUser::create(['name' => 'Otro soporte', 'email' => 'other-notices@example.test', 'password' => 'CloudSegura123!', 'role' => 'operator', 'is_active' => true]);
        $this->sendCloud('POST', 'login', ['email' => $other->email, 'password' => 'CloudSegura123!'])->assertOk();
        $this->sendCloud('GET', 'support/notices')->assertOk()->assertJsonPath('total', 1);
        $this->sendCloud('POST', 'support/tickets/'.$id.'/read', ['event_id' => $second])->assertOk();
        $reply = $this->sendCloud('POST', 'support/tickets/'.$id, ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'kind' => 'reply', 'body' => 'Respuesta de soporte.'])->assertCreated()->json('data.event_id');
        $this->flushSession();
        Auth::forgetGuards();
        $this->actingAs($owner, 'web');
        $this->getJson('/api/v1/support/notices')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.event_id', $reply);
        $this->postJson('/api/v1/support/tickets/'.$id.'/read', ['event_id' => $reply])->assertOk();
        $this->postJson('/api/v1/support/tickets/'.$id.'/read', ['event_id' => $reply])->assertOk();
        $this->getJson('/api/v1/support/notices')->assertOk()->assertJsonPath('total', 0);
        $this->assertDatabaseCount('support_reads', 3);
        $this->assertDatabaseCount('support_events', 3);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_support_notice_acknowledgement_respects_scope_permissions_and_audit_rollback(): void
    {
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $owner = $this->restaurant('support-notice-scope@example.test', 'Avisos A');
        $other = $this->restaurant('support-notice-other@example.test', 'Avisos B');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $this->actingAs($owner, 'web');
        $id = $this->postJson('/api/v1/support/tickets', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'subject' => 'Aviso por sucursal', 'category' => 'technical', 'priority' => 'normal', 'body' => 'Descripcion privada.'])->assertCreated()->json('data.ticket_id');
        $this->user('operator');
        $this->login();
        $event = $this->sendCloud('POST', 'support/tickets/'.$id, ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'kind' => 'reply', 'body' => 'Respuesta privada.'])->assertCreated()->json('data.event_id');
        $this->flushSession();
        Auth::forgetGuards();
        $this->actingAs($other, 'web');
        $this->getJson('/api/v1/support/notices')->assertOk()->assertJsonPath('total', 0);
        $this->postJson('/api/v1/support/tickets/'.$id.'/read', ['event_id' => $event])->assertNotFound();
        $this->flushSession();
        Auth::forgetGuards();
        $this->actingAs($owner, 'web');
        $this->postJson('/api/v1/support/tickets/'.$id.'/read', ['event_id' => $event, 'user_id' => $other->id])->assertUnprocessable();
        $fail = true;
        AuditLog::creating(function ($row) use (&$fail) {
            if ($fail && $row->action === 'support.notice.read') {
                throw new \RuntimeException('Audit failed');
            }
        });
        $this->postJson('/api/v1/support/tickets/'.$id.'/read', ['event_id' => $event])->assertStatus(500);
        $this->assertDatabaseCount('support_reads', 0);
        $fail = false;
        DB::table('users')->where('id', $owner->id)->update(['all_branches' => false]);
        $this->flushSession();
        Auth::forgetGuards();
        $this->actingAs($owner->fresh(), 'web');
        $this->getJson('/api/v1/support/notices')->assertOk()->assertJsonPath('total', 0);
        $this->postJson('/api/v1/support/tickets/'.$id.'/read', ['event_id' => $event])->assertNotFound();
        $cloud = CloudUser::where('email', 'cloud@example.test')->firstOrFail();
        $cloud->role = 'auditor';
        $cloud->save();
        $this->sendCloud('GET', 'support/notices')->assertForbidden();
        $this->sendCloud('POST', 'support/tickets/'.$id.'/read', ['event_id' => $event])->assertForbidden();
        $this->assertDatabaseCount('support_reads', 0);
    }

    public function test_support_attachments_are_private_sanitized_scoped_and_replayed_once(): void
    {
        $root = base_path('../.runtime/support-test-'.bin2hex(random_bytes(8)));
        config(['filesystems.disks.support.root' => $root]);
        Storage::forgetDisk('support');
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $owner = $this->restaurant('support-image@example.test', 'Imagenes');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $this->actingAs($owner, 'web');
        $png = UploadedFile::fake()->image('screen.png', 100, 80)->getContent().'PRIVATE-METADATA';
        $file = fn () => UploadedFile::fake()->createWithContent('screen.png', $png);
        $body = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'subject' => 'Captura de pantalla', 'category' => 'technical', 'priority' => 'normal', 'body' => 'Imagen del error reportado.', 'image' => $file()];
        $id = $this->post('/api/v1/support/tickets', $body, ['Accept' => 'application/json'])->assertCreated()->json('data.ticket_id');
        $this->post('/api/v1/support/tickets', [...$body, 'image' => $file()], ['Accept' => 'application/json'])->assertCreated();
        $this->post('/api/v1/support/tickets', [...$body, 'image' => UploadedFile::fake()->image('other.png', 10, 10)], ['Accept' => 'application/json'])->assertConflict();
        $attachment = SupportAttachment::firstOrFail();
        $this->assertDatabaseCount('support_attachments', 1);
        $this->assertDatabaseCount('support_events', 1);
        $url = 'support/tickets/'.$id.'/attachments/'.$attachment->id;
        $content = $this->get('/api/v1/'.$url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff')->getContent();
        $this->assertStringNotContainsString('PRIVATE-METADATA', $content);
        $this->assertSame($attachment->sha256, hash('sha256', $content));
        $this->getJson('/api/v1/support/tickets/'.$id)->assertOk()->assertJsonPath('events.data.0.attachments.0.id', $attachment->id)->assertJsonMissingPath('events.data.0.attachments.0.stored_path')->assertJsonMissingPath('events.data.0.attachments.0.sha256');
        $this->user('operator');
        $this->login();
        $this->sendCloud('GET', $url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->sendCloud('POST', 'support/tickets/'.$id, ['idempotency_key' => (string) Str::uuid(), 'revision' => '1', 'kind' => 'reply', 'body' => 'Imagen recibida y revisada.', 'image' => $file()])->assertCreated();
        $this->assertDatabaseCount('support_attachments', 2);
        Storage::disk('support')->put($attachment->stored_path, $content.'corrupt');
        $this->sendCloud('GET', $url)->assertConflict();
        $other = $this->restaurant('support-image-other@example.test', 'Otra');
        $this->flushSession();
        Auth::forgetGuards();
        $this->actingAs($other, 'web');
        $this->getJson('/api/v1/'.$url)->assertNotFound();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_support_attachments_reject_unsafe_images_and_clean_only_rolled_back_files(): void
    {
        $root = base_path('../.runtime/support-test-'.bin2hex(random_bytes(8)));
        config(['filesystems.disks.support.root' => $root]);
        Storage::forgetDisk('support');
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $owner = $this->restaurant('support-file-limits@example.test', 'Limites');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $this->actingAs($owner, 'web');
        $body = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'subject' => 'Limites de imagen', 'category' => 'technical', 'priority' => 'normal', 'body' => 'Comprobacion de imagen privada.'];
        foreach ([UploadedFile::fake()->createWithContent('evil.svg', '<svg onload="alert(1)"/>'), UploadedFile::fake()->createWithContent('fake.png', 'not an image'), UploadedFile::fake()->image('large.png', 10, 10)->size(5121)] as $file) {
            $this->post('/api/v1/support/tickets', [...$body, 'image' => $file], ['Accept' => 'application/json'])->assertUnprocessable();
        }
        $fail = true;
        AuditLog::creating(function ($row) use (&$fail) {
            if ($fail && $row->action === 'support.opened') {
                throw new \RuntimeException('Audit failed');
            }
        });
        $this->post('/api/v1/support/tickets', [...$body, 'image' => UploadedFile::fake()->image('screen.png', 20, 20)], ['Accept' => 'application/json'])->assertStatus(500);
        $this->assertDatabaseCount('support_attachments', 0);
        $this->assertSame([], Storage::disk('support')->allFiles());
        $fail = false;
        $id = $this->post('/api/v1/support/tickets', [...$body, 'image' => UploadedFile::fake()->image('screen.png', 20, 20)], ['Accept' => 'application/json'])->assertCreated()->json('data.ticket_id');
        for ($revision = 1; $revision < 20; $revision++) {
            $this->post('/api/v1/support/tickets/'.$id, ['idempotency_key' => (string) Str::uuid(), 'revision' => (string) $revision, 'kind' => 'reply', 'body' => 'Imagen adicional autorizada.', 'image' => UploadedFile::fake()->image('screen.png', 20, 20)], ['Accept' => 'application/json'])->assertCreated();
        }
        $this->post('/api/v1/support/tickets/'.$id, ['idempotency_key' => (string) Str::uuid(), 'revision' => '20', 'kind' => 'reply', 'body' => 'Imagen que excede el limite.', 'image' => UploadedFile::fake()->image('screen.png', 20, 20)], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseCount('support_attachments', 20);
        $this->assertDatabaseCount('support_events', 20);
        $this->assertSame(20, SupportTicket::findOrFail($id)->revision);
        $this->assertCount(20, Storage::disk('support')->allFiles());
    }

    public function test_support_conversation_is_shared_without_restaurant_impersonation_and_replays_once(): void
    {
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $owner = $this->restaurant('support@example.test', 'Soporte');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $this->actingAs($owner, 'web');
        $body = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'subject' => 'Error en impresora', 'category' => 'technical', 'priority' => 'high', 'body' => 'La impresora no responde.'];
        $id = $this->postJson('/api/v1/support/tickets', $body)->assertCreated()->json('data.ticket_id');
        $this->postJson('/api/v1/support/tickets', $body)->assertCreated()->assertJsonPath('data.ticket_id', $id);
        $this->postJson('/api/v1/support/tickets', [...$body, 'subject' => 'Otro asunto'])->assertConflict();
        $this->getJson('/api/v1/support/tickets/'.$id)->assertOk()->assertJsonPath('ticket.revision', 1)->assertJsonPath('ticket.first_response_at', null)->assertJsonPath('events.total', 1);
        $this->user('operator');
        $this->login();
        $reply = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'kind' => 'reply', 'body' => 'Revisa la conexion de tu impresora.'];
        $event = $this->sendCloud('POST', 'support/tickets/'.$id, $reply)->assertCreated()->json('data.event_id');
        $this->sendCloud('POST', 'support/tickets/'.$id, $reply)->assertCreated()->assertJsonPath('data.event_id', $event);
        $this->sendCloud('GET', 'support/tickets/'.$id)->assertOk()->assertJsonPath('ticket.revision', 2)->assertJsonPath('events.total', 2)->assertJsonPath('events.data.0.user_id', null);
        $this->assertNotNull(SupportTicket::findOrFail($id)->first_response_at);
        $this->sendCloud('POST', 'support/tickets/'.$id, [...$reply, 'idempotency_key' => (string) Str::uuid()])->assertConflict();
        $state = ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'kind' => 'state', 'status' => 'resolved', 'body' => 'Impresora conectada correctamente.'];
        $this->sendCloud('POST', 'support/tickets/'.$id, $state)->assertCreated();
        Auth::forgetGuards();
        $this->actingAs($owner, 'web');
        $this->postJson('/api/v1/support/tickets/'.$id, ['idempotency_key' => (string) Str::uuid(), 'revision' => 3, 'kind' => 'reply', 'body' => 'Intento sobre caso resuelto'])->assertUnprocessable();
        $reopen = ['idempotency_key' => (string) Str::uuid(), 'revision' => 3, 'kind' => 'reopen', 'body' => 'La impresora volvio a fallar.'];
        $this->postJson('/api/v1/support/tickets/'.$id, $reopen)->assertCreated();
        $this->postJson('/api/v1/support/tickets/'.$id, $reopen)->assertCreated();
        $this->getJson('/api/v1/support/tickets/'.$id)->assertOk()->assertJsonPath('ticket.status', 'open')->assertJsonPath('ticket.resolved_at', null)->assertJsonPath('events.total', 4);
        $this->assertDatabaseCount('cloud_billing_documents', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1, CloudAuditLog::where('action', 'cloud.support.write')->where('context->event_id', $event)->count());
    }

    public function test_support_respects_tenant_branch_permissions_and_audit_rollback(): void
    {
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $owner = $this->restaurant('support-a@example.test', 'Empresa A');
        $other = $this->restaurant('support-b@example.test', 'Empresa B');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $foreign = DB::table('branches')->where('tenant_id', $other->tenant_id)->value('id');
        $this->actingAs($owner, 'web');
        $body = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'subject' => 'Ticket de empresa A', 'category' => 'technical', 'priority' => 'normal', 'body' => 'Solicitud privada de la empresa A.'];
        $this->postJson('/api/v1/support/tickets', [...$body, 'branch_id' => $foreign])->assertNotFound();
        $fail = true;
        AuditLog::creating(function ($row) use (&$fail) {
            if ($fail && $row->action === 'support.opened') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson('/api/v1/support/tickets', $body)->assertStatus(500);
        $this->assertDatabaseCount('support_tickets', 0);
        $this->assertDatabaseCount('support_events', 0);
        $fail = false;
        $id = $this->postJson('/api/v1/support/tickets', $body)->assertCreated()->json('data.ticket_id');
        $this->flushSession();
        Auth::forgetGuards();
        $this->actingAs($other, 'web');
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('company.id', $other->tenant_id);
        $this->getJson('/api/v1/support/tickets')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/v1/support/tickets/'.$id)->assertNotFound();
        $this->postJson('/api/v1/support/tickets/'.$id, ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'kind' => 'reply', 'body' => 'Acceso cruzado'])->assertNotFound();
        DB::table('users')->where('id', $owner->id)->update(['all_branches' => false]);
        $this->flushSession();
        Auth::forgetGuards();
        $this->actingAs($owner->fresh(), 'web');
        $this->getJson('/api/v1/support/tickets/'.$id)->assertNotFound();
        $this->getJson('/api/v1/support/branches')->assertOk()->assertJsonCount(0);
        $this->user('auditor');
        $this->login();
        $this->sendCloud('GET', 'support/tickets')->assertForbidden();
        $this->assertDatabaseCount('support_tickets', 1);
        $this->assertDatabaseCount('support_events', 1);
    }

    public function test_cloud_dashboard_daily_evolution_preserves_negative_reversal_day_and_exact_totals(): void
    {
        [$owner, $period, $body, $path] = $this->billingWork();
        $id = $this->sendCloud('POST', $path, $body)->assertCreated()->json('data.id');
        $day = CarbonImmutable::now('America/Bogota')->toDateString();
        $pay = ['operation_id' => (string) Str::uuid(), 'kind' => 'payment', 'revision' => 1, 'expected_due' => '100.10', 'currency' => 'USD', 'amount' => '60.01', 'method' => 'cash', 'reason' => 'Cobro declarado', 'observations' => null, 'confirmed' => true];
        $entry = $this->sendCloud('POST', $path.'/'.$id.'/entries', $pay)->assertCreated()->json('data.entry_id');
        $this->travelTo(CarbonImmutable::now('America/Bogota')->addDay());
        $this->login();
        $next = CarbonImmutable::now('America/Bogota')->toDateString();
        $this->sendCloud('POST', $path.'/'.$id.'/entries', ['operation_id' => (string) Str::uuid(), 'kind' => 'payment_reversal', 'revision' => 2, 'expected_due' => '40.09', 'currency' => 'USD', 'amount' => '20.00', 'target_entry_id' => $entry, 'reason' => 'Reversion posterior', 'observations' => null, 'confirmed' => true])->assertCreated();
        $result = $this->sendCloud('GET', 'dashboard/financial?from='.$day.'&to='.$next)->assertOk()->assertJsonPath('evolution.0.currency', 'USD')->assertJsonCount(2, 'evolution.0.days')->assertJsonPath('evolution.0.days.0.day', $day)->assertJsonPath('evolution.0.days.0.billed', '100.10')->assertJsonPath('evolution.0.days.0.received', '60.01')->assertJsonPath('evolution.0.days.0.net_received', '60.01')->assertJsonPath('evolution.0.days.1.day', $next)->assertJsonPath('evolution.0.days.1.billed', '0.00')->assertJsonPath('evolution.0.days.1.reversed', '20.00')->assertJsonPath('evolution.0.days.1.net_received', '-20.00')->assertJsonPath('currencies.0.net_received', '40.01')->json();
        $sum = '0.00';
        foreach ($result['evolution'][0]['days'] as $row) {
            $sum = bcadd($sum, $row['net_received'], 2);
        }
        $this->assertSame($result['currencies'][0]['net_received'], $sum);
        $this->sendCloud('GET', 'dashboard/financial?from=2000-01-01&to=2000-01-03')->assertOk()->assertJsonCount(3, 'evolution.0.days')->assertJsonPath('evolution.0.days.1.billed', '0.00')->assertJsonPath('evolution.0.days.2.net_received', '0.00');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_dashboard_portfolio_counts_real_companies_coverage_and_period_events(): void
    {
        [$owner, $id] = $this->billingWork();
        $source = CloudSubscriptionEvent::findOrFail($id);
        $other = $this->restaurant('portfolio-other@example.test', 'Otra empresa');
        $this->sendCloud('POST', 'companies/'.$other->tenant_id.'/access', ['operation_id' => (string) Str::uuid(), 'revision' => 0, 'state' => 'suspended', 'reason' => 'Suspension de prueba', 'confirmed' => true])->assertOk();
        $future = $source->replicate();
        $future->forceFill(['revision' => 2, 'kind' => 'renewed', 'starts_at' => $source->ends_at, 'ends_at' => $source->ends_at->addMonth()])->save();
        CloudSubscriptionTransition::create(['tenant_id' => $owner->tenant_id, 'cloud_subscription_id' => $source->cloud_subscription_id, 'revision' => 3, 'from_state' => 'enabled', 'to_state' => 'cancelled', 'timezone' => 'America/Bogota', 'reason' => 'No renovar', 'created_by' => $source->created_by, 'created_at' => now()]);
        $date = now()->toDateString();
        $url = 'dashboard/portfolio?from='.$date.'&to='.$date;
        $this->sendCloud('GET', $url)->assertOk()->assertJsonPath('counts.companies', 2)->assertJsonPath('counts.active_companies', 1)->assertJsonPath('counts.suspended_companies', 1)->assertJsonPath('counts.new_companies', 2)->assertJsonPath('counts.active_subscriptions', 1)->assertJsonPath('counts.expired_subscriptions', 0)->assertJsonPath('counts.renewals', 1)->assertJsonPath('counts.cancellations', 1)->assertJsonPath('counts.branches', 2)->assertJsonPath('counts.employees', 0)->assertJsonPath('counts.terminals', 0)->assertJsonPath('plans.0.plan_id', $source->cloud_plan_id)->assertJsonPath('plans.0.companies', 1)->assertJsonPath('new_companies_by_day.0.companies', 2);
        $this->sendCloud('GET', 'dashboard/portfolio?from=2000-01-01&to=2000-01-01')->assertOk()->assertJsonPath('counts.new_companies', 0)->assertJsonPath('counts.renewals', 0)->assertJsonPath('counts.cancellations', 0)->assertJsonPath('counts.active_subscriptions', 1)->assertJsonCount(0, 'new_companies_by_day');
        $this->sendCloud('GET', 'dashboard/portfolio?from=2000-01-01&to=2002-01-01')->assertUnprocessable();
        $cloud = CloudUser::where('email', 'cloud@example.test')->firstOrFail();
        $cloud->role = 'auditor';
        $cloud->save();
        $this->sendCloud('GET', $url)->assertForbidden();
        $this->assertDatabaseCount('cloud_billing_documents', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_dashboard_normalizes_current_contracts_without_counting_future_periods_or_cash(): void
    {
        [$owner, $id] = $this->billingWork();
        $source = CloudSubscriptionEvent::findOrFail($id);
        $original = $source->getRawOriginal();
        $other = $this->restaurant('annual-dashboard@example.test', 'Contrato anual');
        $root = CloudSubscription::create(['tenant_id' => $other->tenant_id, 'public_id' => (string) Str::uuid(), 'created_by' => $source->created_by, 'created_at' => now()]);
        $annual = $source->replicate();
        $annual->forceFill(['tenant_id' => $other->tenant_id, 'cloud_subscription_id' => $root->id, 'currency' => 'EUR', 'cycle' => 'annual', 'amount' => '100.00', 'ends_at' => now()->addYear()])->save();
        $future = $source->replicate();
        $future->forceFill(['revision' => 2, 'starts_at' => $source->ends_at, 'ends_at' => $source->ends_at->addMonth(), 'amount' => '500.00'])->save();
        $date = CarbonImmutable::now('America/Bogota')->toDateString();
        $response = $this->sendCloud('GET', 'dashboard/financial?from='.$date.'&to='.$date)->assertOk();
        $response->assertJsonPath('contractual.0.currency', 'EUR')->assertJsonPath('contractual.0.mrr', '8.33')->assertJsonPath('contractual.0.arr', '100.00')->assertJsonPath('contractual.0.contracts', 1);
        $response->assertJsonPath('contractual.1.currency', 'USD')->assertJsonPath('contractual.1.mrr', '100.10')->assertJsonPath('contractual.1.arr', '1201.20')->assertJsonPath('contractual.1.contracts', 1)->assertJsonCount(0, 'currencies');
        $futureDate = $source->ends_at->addDay();
        $this->travelTo($futureDate);
        $this->login();
        $this->sendCloud('GET', 'dashboard/financial?from='.$date.'&to='.$date)->assertOk()->assertJsonPath('contractual.1.mrr', '500.00')->assertJsonPath('contractual.1.arr', '6000.00')->assertJsonPath('contractual.1.contracts', 1);
        $this->assertSame($original, CloudSubscriptionEvent::findOrFail($id)->getRawOriginal());
        $this->assertDatabaseCount('cloud_billing_documents', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cloud_dashboard_uses_real_ledger_and_keeps_current_balance_separate_from_period(): void
    {
        [$owner, $period, $body, $path] = $this->billingWork();
        $id = $this->sendCloud('POST', $path, $body)->assertCreated()->json('data.id');
        $pay = ['operation_id' => (string) Str::uuid(), 'kind' => 'payment', 'revision' => 1, 'expected_due' => '100.10', 'currency' => 'USD', 'amount' => '60.01', 'method' => 'cash', 'reason' => 'Cobro declarado', 'observations' => null, 'confirmed' => true];
        $entry = $this->sendCloud('POST', $path.'/'.$id.'/entries', $pay)->assertCreated()->json('data.entry_id');
        $this->sendCloud('POST', $path.'/'.$id.'/entries', ['operation_id' => (string) Str::uuid(), 'kind' => 'payment_reversal', 'revision' => 2, 'expected_due' => '40.09', 'currency' => 'USD', 'amount' => '20.00', 'target_entry_id' => $entry, 'reason' => 'Reversion justificada', 'observations' => null, 'confirmed' => true])->assertCreated();
        $date = CarbonImmutable::now('America/Bogota')->toDateString();
        $this->sendCloud('GET', 'dashboard/financial?from='.$date.'&to='.$date)->assertOk()->assertJsonPath('currencies.0.currency', 'USD')->assertJsonPath('currencies.0.billed', '100.10')->assertJsonPath('currencies.0.received', '60.01')->assertJsonPath('currencies.0.reversed', '20.00')->assertJsonPath('currencies.0.net_received', '40.01')->assertJsonPath('currencies.0.outstanding', '60.09')->assertJsonPath('currencies.0.documents', 1);
        $this->sendCloud('GET', 'dashboard/financial?from=2000-01-01&to=2000-01-01')->assertOk()->assertJsonPath('currencies.0.billed', '0.00')->assertJsonPath('currencies.0.net_received', '0.00')->assertJsonPath('currencies.0.outstanding', '60.09');
        $this->sendCloud('GET', 'dashboard/financial?from=2000-01-01&to=2002-01-01')->assertUnprocessable();
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $user = CloudUser::where('email', 'cloud@example.test')->firstOrFail();
        $user->role = 'auditor';
        $user->save();
        $this->sendCloud('GET', 'dashboard/financial?from='.$date.'&to='.$date)->assertForbidden();
    }

    public function test_cloud_billing_issues_one_frozen_internal_document_and_never_changes_restaurant_finances(): void
    {
        [$owner,$period,$body,$path] = $this->billingWork();
        $original = CloudSubscriptionEvent::findOrFail($period)->getRawOriginal();
        $result = $this->sendCloud('POST', $path, $body)->assertCreated()->json('data');
        $this->sendCloud('POST', $path, $body)->assertCreated()->assertJsonPath('data.id', $result['id']);
        $this->sendCloud('POST', $path, [...$body, 'concept' => 'Otro concepto'])->assertConflict();
        $this->sendCloud('POST', $path, [...$body, 'operation_id' => (string) Str::uuid()])->assertConflict();
        $this->sendCloud('GET', $path.'/'.$result['id'])->assertOk()->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.amount', '100.10')->assertJsonPath('data.balance.due', '100.10')->assertJsonPath('data.balance.revision', 1)->assertJsonPath('data.contract_snapshot.revision', 1);
        $other = $this->restaurant('billing-other@example.test', 'Otra');
        $this->sendCloud('GET', 'companies/'.$other->tenant_id.'/billing/'.$result['id'])->assertNotFound();
        $this->sendCloud('POST', 'companies/'.$other->tenant_id.'/billing', [...$body, 'operation_id' => (string) Str::uuid()])->assertNotFound();
        $this->assertSame($original, CloudSubscriptionEvent::findOrFail($period)->getRawOriginal());
        $this->assertDatabaseCount('cloud_billing_documents', 1);
        foreach (['sales', 'payments', 'cash_movements', 'cloud_billing_entries'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_cloud_billing_partial_payments_credits_and_reversals_keep_exact_balances_and_reports(): void
    {
        [$owner,$period,$body,$path] = $this->billingWork();
        $id = $this->sendCloud('POST', $path, $body)->assertCreated()->json('data.id');
        $pay = ['operation_id' => (string) Str::uuid(), 'kind' => 'payment', 'revision' => 1, 'expected_due' => '100.10', 'currency' => 'USD', 'amount' => '60.01', 'method' => 'transfer', 'reference' => 'Declaracion manual, no banco', 'reason' => 'Pago recibido manualmente', 'observations' => null, 'confirmed' => true];
        $entry = $this->sendCloud('POST', $path.'/'.$id.'/entries', $pay)->assertCreated()->json('data.entry_id');
        $this->sendCloud('POST', $path.'/'.$id.'/entries', $pay)->assertCreated()->assertJsonPath('data.entry_id', $entry);
        $this->sendCloud('POST', $path.'/'.$id.'/entries', [...$pay, 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'expected_due' => '40.09', 'amount' => '40.10'])->assertUnprocessable();
        $this->sendCloud('POST', $path.'/'.$id.'/entries', [...$pay, 'operation_id' => (string) Str::uuid(), 'currency' => 'COP'])->assertConflict();
        $base = ['operation_id' => (string) Str::uuid(), 'kind' => 'credit', 'revision' => 2, 'expected_due' => '40.09', 'currency' => 'USD', 'amount' => '10.00', 'reason' => 'Ajuste comercial autorizado', 'observations' => null, 'confirmed' => true];
        $credit = $this->sendCloud('POST', $path.'/'.$id.'/entries', $base)->assertCreated()->json('data.entry_id');
        $this->sendCloud('POST', $path.'/'.$id.'/entries', [...$base, 'operation_id' => (string) Str::uuid(), 'kind' => 'payment_reversal', 'revision' => 3, 'expected_due' => '30.09', 'amount' => '20.00', 'target_entry_id' => $entry])->assertCreated();
        $this->sendCloud('POST', $path.'/'.$id.'/entries', [...$base, 'operation_id' => (string) Str::uuid(), 'kind' => 'credit_reversal', 'revision' => 4, 'expected_due' => '50.09', 'amount' => '5.00', 'target_entry_id' => $credit])->assertCreated();
        $this->sendCloud('GET', $path.'/'.$id)->assertOk()->assertJsonPath('data.balance.paid', '40.01')->assertJsonPath('data.balance.credited', '5.00')->assertJsonPath('data.balance.due', '55.09')->assertJsonPath('data.balance.revision', 5);
        $date = CarbonImmutable::now('America/Bogota')->toDateString();
        $report = $this->sendCloud('GET', $path.'/report?from='.$date.'&to='.$date.'&basis=documents')->assertOk()->assertJsonPath('summary.0.billed', '100.10')->assertJsonPath('summary.0.paid', '40.01')->assertJsonPath('summary.0.due', '55.09')->json();
        $zip = new \ZipArchive;
        $file = tempnam(sys_get_temp_dir(), 'nx-bill-');
        file_put_contents($file, base64_decode($report['spreadsheet_base64'], true));
        $this->assertTrue($zip->open($file));
        $this->assertStringContainsString('55.09', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($file);
        $this->sendCloud('GET', $path.'/report?from='.$date.'&to='.$date.'&basis=payments')->assertOk()->assertJsonPath('summary.0.paid', '40.01')->assertJsonMissingPath('summary.0.billed');
        $this->assertDatabaseCount('cloud_billing_entries', 4);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_cloud_billing_rejects_stale_over_reversal_and_rolls_back_audit_failure(): void
    {
        [$owner,$period,$body,$path] = $this->billingWork();
        $id = $this->sendCloud('POST', $path, $body)->assertCreated()->json('data.id');
        $pay = ['operation_id' => (string) Str::uuid(), 'kind' => 'payment', 'revision' => 1, 'expected_due' => '100.10', 'currency' => 'USD', 'amount' => '100.10', 'method' => 'cash', 'reason' => 'Dinero recibido', 'observations' => null, 'confirmed' => true];
        $fail = true;
        CloudAuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'cloud.billing.payment') {
                throw new \RuntimeException('Fallo de auditoria');
            }
        });
        $this->sendCloud('POST', $path.'/'.$id.'/entries', $pay)->assertServerError();
        $this->assertDatabaseCount('cloud_billing_entries', 0);
        $fail = false;
        $entry = $this->sendCloud('POST', $path.'/'.$id.'/entries', $pay)->assertCreated()->json('data.entry_id');
        $this->sendCloud('POST', $path.'/'.$id.'/entries', [...$pay, 'operation_id' => (string) Str::uuid()])->assertConflict();
        $reverse = ['operation_id' => (string) Str::uuid(), 'kind' => 'payment_reversal', 'revision' => 2, 'expected_due' => '0', 'currency' => 'USD', 'amount' => '100.11', 'target_entry_id' => $entry, 'reason' => 'Corregir pago original', 'observations' => null, 'confirmed' => true];
        $this->sendCloud('POST', $path.'/'.$id.'/entries', $reverse)->assertUnprocessable();
        $this->sendCloud('POST', $path.'/'.$id.'/entries', [...$reverse, 'amount' => '100.10'])->assertCreated();
        $this->sendCloud('POST', $path.'/'.$id.'/entries', [...$reverse, 'operation_id' => (string) Str::uuid(), 'revision' => 3, 'expected_due' => '100.10', 'amount' => '0.01'])->assertUnprocessable();
        $this->sendCloud('GET', $path.'/'.$id)->assertOk()->assertJsonPath('data.balance.due', '100.10');
        $this->assertDatabaseCount('cloud_billing_entries', 2);
        $this->expectException(\LogicException::class);
        CloudBillingDocument::findOrFail($id)->update(['amount' => '1']);
    }

    public function test_cloud_billing_platform_permissions_exclude_restaurant_and_readonly_roles(): void
    {
        [$owner,$period,$body,$path] = $this->billingWork();
        $cloud = CloudUser::where('email', 'cloud@example.test')->firstOrFail();
        $cloud->role = 'auditor';
        $cloud->save();
        $this->sendCloud('GET', $path)->assertForbidden();
        $this->sendCloud('POST', $path, $body)->assertForbidden();
        $this->sendCloud('GET', $path.'/report?from=2026-01-01&to=2026-01-31&basis=documents')->assertForbidden();
        $this->assertDatabaseCount('cloud_billing_documents', 0);
    }

    private function restrictCashWork(string $email, bool $paid = false, bool $nonCash = false): array
    {
        $work = $this->commercialOperationWork($email);
        $other = $this->postJson('/api/v1/orders', [...$work['body'], 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
        $sale = null;
        if ($paid) {
            $method = $nonCash ? $this->postJson('/api/v1/payment-methods', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Transferencia', 'code' => 'transfer', 'kind' => 'non_cash', 'is_active' => true])->assertCreated()->json('data') : null;
            $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['cash']['id'], 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '0', 'expected_total' => '10.00', 'received_amount' => '10.00', ...($method ? ['payment_method_id' => $method['id'], 'method_revision' => 1, 'payment_reference' => 'Declaracion manual'] : [])])->assertCreated()->json('data');
        }
        $this->postJson('/api/v1/cash/sessions/'.$work['cash']['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => $paid ? 2 : 1, 'counted_amount' => $paid && ! $nonCash ? '110' : '100'])->assertOk();
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['inventory']]);
        $this->sendCloud('POST', 'companies/'.$work['owner']->tenant_id.'/subscription', $this->subscriptionData($plan))->assertCreated();
        $this->actingAs($work['owner'], 'web');
        $order = $this->getJson('/api/v1/orders/'.$work['order']['id'])->assertOk()->json('data');
        $opening = ['idempotency_key' => (string) Str::uuid(), 'currency' => 'COP', 'opening_amount' => '20', 'completion_order_id' => $order['id'], 'completion_order_revision' => $order['revision'], 'completion_mode' => $paid ? 'refund' : 'settle', 'completion_reason' => 'Terminar obligacion previa', 'completion_confirmed' => true, ...($sale ? ['completion_sale_revision' => $sale['revision']] : [])];

        return [...$work, 'other' => $other, 'sale' => $sale, 'order' => $order, 'completion' => $opening];
    }

    public function test_cloud_cash_completion_collects_only_authorized_order_and_keeps_replay_closed(): void
    {
        $work = $this->restrictCashWork('cash-completion@example.test');
        $path = '/api/v1/cash/registers/'.$work['register']['id'].'/open';
        $this->postJson($path, [...$work['opening'], 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->postJson($path, [...$work['completion'], 'completion_order_revision' => 99])->assertConflict();
        $this->postJson($path, [...$work['completion'], 'completion_confirmed' => false])->assertUnprocessable();
        $session = $this->postJson($path, $work['completion'])->assertCreated()->assertJsonPath('data.completion_order_id', $work['order']['id'])->json('data');
        $this->postJson($path, $work['completion'])->assertCreated()->assertJsonPath('data.id', $session['id']);
        $this->postJson('/api/v1/cash/sessions/'.$session['id'].'/movements', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'type' => 'income', 'amount' => '1', 'reason' => 'No permitido'])->assertConflict();
        $collect = ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $session['id'], 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '0', 'expected_total' => '10.00', 'received_amount' => '10.00'];
        $this->postJson('/api/v1/orders/'.$work['other']['id'].'/collect', $collect)->assertConflict();
        $this->assertDatabaseCount('sales', 0);
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $collect)->assertCreated()->assertJsonPath('data.status', 'paid')->json('data');
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $collect)->assertCreated()->assertJsonPath('data.id', $sale['id']);
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $session['id'], 'cash_revision' => 2, 'sale_revision' => $sale['revision'], 'reason' => 'Modo incorrecto'])->assertConflict();
        $this->postJson('/api/v1/cash/sessions/'.$session['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'counted_amount' => '30'])->assertOk();
        $this->postJson($path, $work['completion'])->assertCreated()->assertJsonPath('data.status', 'closed');
        $this->postJson($path, [...$work['completion'], 'idempotency_key' => (string) Str::uuid(), 'completion_sale_revision' => $sale['revision'], 'completion_order_revision' => $this->getJson('/api/v1/orders/'.$work['order']['id'])->json('data.revision')])->assertConflict();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('sale_refunds', 0);
        $this->assertDatabaseCount('cash_sessions', 2);
    }

    public static function completionRefundMethods(): array
    {
        return [[false], [true]];
    }

    #[DataProvider('completionRefundMethods')]
    public function test_cloud_cash_completion_refunds_cash_and_non_cash_without_creating_new_cash_access(bool $nonCash): void
    {
        $work = $this->restrictCashWork('cash-completion-refund@example.test', true, $nonCash);
        $path = '/api/v1/cash/registers/'.$work['register']['id'].'/open';
        $this->postJson($path, [...$work['completion'], 'completion_mode' => 'settle'])->assertConflict();
        $session = $this->postJson($path, $work['completion'])->assertCreated()->json('data');
        $refund = ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $session['id'], 'cash_revision' => 1, 'sale_revision' => $work['sale']['revision'], 'reason' => 'Devolucion autorizada', 'refund_reference' => 'Confirmacion manual de devolucion'];
        $this->postJson('/api/v1/sales/'.$work['sale']['id'].'/refund', $refund)->assertOk()->assertJsonPath('data.status', 'refunded');
        $this->postJson('/api/v1/sales/'.$work['sale']['id'].'/refund', $refund)->assertOk();
        $this->getJson('/api/v1/cash/sessions/'.$session['id'])->assertOk()->assertJsonPath('data.expected_amount', $nonCash ? '20.0000' : '10.0000')->assertJsonPath('data.revision', 2);
        $this->postJson('/api/v1/cash/sessions/'.$session['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'counted_amount' => $nonCash ? '20' : '10'])->assertOk();
        $this->assertDatabaseCount('sale_refunds', 1);
        $this->assertDatabaseCount('cash_movements', $nonCash ? 0 : 2);
    }

    public function test_cloud_cash_completion_rejects_uncommitted_context_other_branch_and_audit_failure(): void
    {
        $work = $this->restrictCashWork('cash-completion-guard@example.test');
        $path = '/api/v1/cash/registers/'.$work['register']['id'].'/open';
        app(TenantContext::class)->run($work['owner']->tenant_id, fn () => Order::findOrFail($work['order']['id'])->update(['commercial_context' => ['schema_version' => 1, 'allowed_modules' => []]]));
        $this->postJson($path, $work['completion'])->assertForbidden();
        app(TenantContext::class)->run($work['owner']->tenant_id, function () use ($work) {
            $branch = Branch::create(['code' => 'EXTRA', 'name' => 'Extra', 'is_active' => true]);
            Order::findOrFail($work['order']['id'])->update(['commercial_context' => null, 'branch_id' => $branch->id]);
        });
        $this->postJson($path, $work['completion'])->assertNotFound();
        app(TenantContext::class)->run($work['owner']->tenant_id, fn () => Order::findOrFail($work['order']['id'])->update(['branch_id' => $work['branch']]));
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'cash.opened') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($path, $work['completion'])->assertServerError();
        $this->assertDatabaseCount('cash_sessions', 1);
        $this->assertDatabaseMissing('idempotency_records', ['key' => $work['completion']['idempotency_key']]);
        $fail = false;
        $this->postJson($path, $work['completion'])->assertCreated();
        $this->assertDatabaseCount('cash_sessions', 2);
    }

    public function test_cloud_payment_capabilities_block_new_electronic_uses_but_preserve_previous_order(): void
    {
        $work = $this->commercialOperationWork('payment-caps@example.test');
        $method = $this->postJson('/api/v1/payment-methods', ['idempotency_key' => (string) Str::uuid(), 'code' => 'transfer', 'name' => 'Transferencia', 'kind' => 'non_cash', 'is_active' => true])->assertCreated()->json('data');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['pos', 'cash', 'pickup'], 'payment_capabilities' => []]);
        $path = 'companies/'.$work['owner']->tenant_id;
        $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated();
        $this->actingAs($work['owner'], 'web');
        $new = $this->postJson('/api/v1/orders', [...$work['body'], 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
        $this->getJson('/api/v1/payment-methods?status=active&branch_id='.$work['branch'].'&channel=takeaway&order_id='.$new['id'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.kind', 'cash');
        $body = ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['cash']['id'], 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '0', 'expected_total' => '10', 'received_amount' => '10', 'payment_method_id' => $method['id'], 'method_revision' => 1, 'payment_reference' => 'Declaracion manual'];
        $this->postJson('/api/v1/orders/'.$new['id'].'/collect', $body)->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $body)->assertCreated()->assertJsonPath('data.status', 'paid');
        $this->getJson('/api/v1/cash/sessions/'.$work['cash']['id'])->assertJsonPath('data.expected_amount', '100.0000');
        $this->assertSame([], CloudSubscriptionEvent::firstOrFail()->conditions['payment_capabilities']);
    }

    public function test_cloud_payment_capability_exceptions_preserve_committed_partial_payment_after_withdrawal(): void
    {
        $work = $this->commercialOperationWork('payment-caps-exception@example.test');
        $method = $this->postJson('/api/v1/payment-methods', ['idempotency_key' => (string) Str::uuid(), 'code' => 'transfer', 'name' => 'Transferencia', 'kind' => 'non_cash', 'is_active' => true])->assertCreated()->json('data');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['pos', 'cash', 'pickup'], 'payment_capabilities' => []]);
        $path = 'companies/'.$work['owner']->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $this->actingAs($work['owner'], 'web');
        $order = $this->postJson('/api/v1/orders', [...$work['body'], 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
        $manual = [...$this->exceptionData(1, $period), 'resource' => 'capability:manual_electronic', 'enabled' => true, 'limit' => null, 'unlimited' => null];
        $grant = $this->sendCloud('POST', $path.'/license/exceptions', $manual)->assertCreated()->json('data.exception_id');
        $this->sendCloud('POST', $path.'/license/exceptions', [...$manual, 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'resource' => 'capability:partial_mixed'])->assertCreated();
        $this->actingAs($work['owner'], 'web');
        $sale = $this->postJson('/api/v1/orders/'.$order['id'].'/collect', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['cash']['id'], 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '0', 'expected_total' => '10', 'payment_amount' => '4', 'received_amount' => '4', 'payment_method_id' => $method['id'], 'method_revision' => 1, 'payment_reference' => 'Primer abono'])->assertCreated()->json('data');
        $this->sendCloud('POST', $path.'/license/exceptions', [...$manual, 'operation_id' => (string) Str::uuid(), 'revision' => 3, 'action' => 'withdraw', 'expected_exception_id' => $grant, 'enabled' => null])->assertCreated();
        $this->actingAs($work['owner'], 'web');
        $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['cash']['id'], 'cash_revision' => 2, 'sale_revision' => $sale['revision'], 'expected_balance' => '6', 'payments' => [['payment_method_id' => $method['id'], 'method_revision' => 1, 'amount' => '6', 'received_amount' => '6', 'reference' => 'Saldo final']]])->assertOk()->assertJsonPath('data.balance_due', '0.0000');
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_cloud_payment_instrument_capacity_uses_real_active_counts_and_authorized_limit_exceptions(): void
    {
        $work = $this->commercialOperationWork('payment-capacity@example.test');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['pos', 'cash'], 'payment_capabilities' => ['receivers'], 'payment_receiver_limit' => 1, 'payment_receiver_unlimited' => false]);
        $path = 'companies/'.$work['owner']->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $this->actingAs($work['owner'], 'web');
        $body = ['idempotency_key' => (string) Str::uuid(), 'kind' => 'receiver', 'code' => 'demo1', 'name' => 'Cuenta DEMO', 'currency' => 'COP', 'is_active' => true, 'branch_ids' => null, 'details' => ['institution' => 'DEMO', 'holder' => 'DEMO', 'identifier' => 'DEMO-NO-REAL', 'account_type' => 'wallet']];
        $first = $this->postJson('/api/v1/payment-instruments', $body)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/payment-instruments', $body)->assertCreated()->assertJsonPath('data.id', $first);
        $second = [...$body, 'idempotency_key' => (string) Str::uuid(), 'code' => 'demo2', 'name' => 'Otra DEMO'];
        $this->postJson('/api/v1/payment-instruments', $second)->assertConflict();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.payment_usage.payment_receiver', 1)->assertJsonPath('data.terms.limits.payment_receiver.limit', 1)->assertJsonMissingPath('data.payment_instruments');
        $this->sendCloud('POST', $path.'/license/exceptions', [...$this->exceptionData(1, $period), 'resource' => 'limit:payment_receiver', 'enabled' => null, 'limit' => 2, 'unlimited' => false])->assertCreated();
        $this->actingAs($work['owner'], 'web');
        $this->postJson('/api/v1/payment-instruments', $second)->assertCreated();
        $this->sendCloud('GET', $path.'/license')->assertJsonPath('data.payment_usage.payment_receiver', 2)->assertJsonPath('data.terms.limits.payment_receiver.limit', 2);
        $this->assertSame(1, CloudSubscriptionEvent::firstOrFail()->conditions['payment_receiver_limit']);
    }

    public function test_cloud_new_plans_require_cash_with_pos_and_keep_version_history(): void
    {
        $this->user();
        $this->login();
        $this->sendCloud('POST', 'plans', [...$this->planData(), 'modules' => ['pos']])->assertUnprocessable()->assertJsonValidationErrors('modules');
        $this->assertDatabaseCount('cloud_plans', 0);
        $plan = $this->subscriptionPlan();
        $this->sendCloud('PUT', 'plans/'.$plan['id'], [...$this->planData(), 'operation_id' => (string) Str::uuid(), 'revision' => $plan['revision'], 'modules' => ['pos']])->assertUnprocessable();
        $this->assertDatabaseCount('cloud_plan_versions', 2);
    }

    public function test_cloud_previous_pos_contract_includes_cash_operationally_without_rewriting_terms(): void
    {
        $owner = $this->restaurant('dependency-old@example.test', 'Contrato anterior');
        $actor = $this->user();
        $this->login();
        $conditions = [...$this->planData(), 'state' => 'active', 'visible' => false, 'monthly_price' => '100.10', 'currency' => 'USD', 'branch_limit' => 1, 'modules' => ['pos']];
        unset($conditions['operation_id'], $conditions['revision'], $conditions['confirmed'], $conditions['reason']);
        $plan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $actor->id]);
        $version = CloudPlanVersion::create(['cloud_plan_id' => $plan->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => $conditions, 'reason' => 'Fixture anterior a dependencia', 'created_by' => $actor->id, 'created_at' => now()]);
        $root = CloudSubscription::create(['tenant_id' => $owner->tenant_id, 'public_id' => (string) Str::uuid(), 'created_by' => $actor->id, 'created_at' => now()]);
        $period = CloudSubscriptionEvent::create(['tenant_id' => $owner->tenant_id, 'cloud_subscription_id' => $root->id, 'cloud_plan_id' => $plan->id, 'cloud_plan_version_id' => $version->id, 'revision' => 1, 'schema_version' => 1, 'kind' => 'assigned', 'cycle' => 'monthly', 'company_name' => 'Contrato anterior', 'currency' => 'USD', 'amount' => '100.10', 'timezone' => 'America/Bogota', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'conditions' => $conditions, 'reason' => 'Fixture anterior', 'created_by' => $actor->id, 'created_at' => now()]);
        $path = 'companies/'.$owner->tenant_id;
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonCount(1, 'data.base_terms.modules')->assertJsonPath('data.terms.modules.1.code', 'cash')->assertJsonPath('data.terms.modules.1.included_by', 'pos');
        $exception = [...$this->exceptionData(1, $period->id), 'resource' => 'module:cash', 'enabled' => false, 'limit' => null, 'unlimited' => null];
        $this->sendCloud('POST', $path.'/license/exceptions', $exception)->assertUnprocessable();
        $this->actingAs($owner, 'web')->withHeader('Origin', 'http://127.0.0.1:5174');
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('commercial_rights.modules.cash.can_start', true);
        $register = $this->getJson('/api/v1/cash/registers')->assertOk()->json('data.0.id');
        $this->postJson('/api/v1/cash/registers/'.$register.'/open', ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '0', 'currency' => 'COP'])->assertCreated();
        $this->assertSame(['pos'], $period->fresh()->conditions['modules']);
        $this->assertSame(['pos'], $version->fresh()->conditions['modules']);
        $this->assertDatabaseCount('cloud_subscription_events', 1);
        $this->assertDatabaseCount('cloud_license_exceptions', 0);
    }

    public function test_cloud_evidence_storage_is_explicit_and_capture_grant_survives_withdrawal(): void
    {
        Storage::fake('payment_evidence');
        $work = $this->commercialOperationWork('evidence-cloud@example.test');
        $config = PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash']));
        $method = $this->postJson('/api/v1/payment-methods', ['idempotency_key' => (string) Str::uuid(), 'code' => 'transfer', 'name' => 'Transferencia', 'kind' => 'non_cash', 'is_active' => true, 'configuration' => [...$config, 'evidence_requirement' => 'required']])->assertCreated()->json('data');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['pos', 'cash', 'pickup'], 'payment_capabilities' => ['manual_electronic', 'evidence'], 'payment_storage_mb_limit' => 1, 'payment_storage_mb_unlimited' => false]);
        $path = 'companies/'.$work['owner']->tenant_id;
        $period = $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated()->json('data.event_id');
        $this->actingAs($work['owner'], 'web');
        $capture = $this->postJson('/api/v1/payment-captures', ['idempotency_key' => (string) Str::uuid(), 'order_id' => $work['order']['id'], 'order_revision' => 1, 'cash_session_id' => $work['cash']['id'], 'payment_method_id' => $method['id'], 'method_revision' => 1, 'amount' => '10'])->assertCreated()->json('data');
        $this->sendCloud('POST', $path.'/license/exceptions', [...$this->exceptionData(1, $period), 'resource' => 'capability:evidence', 'enabled' => false, 'limit' => null, 'unlimited' => null])->assertCreated();
        $this->actingAs($work['owner'], 'web');
        $file = UploadedFile::fake()->image('proof.jpg');
        $evidence = $this->post('/api/v1/payment-captures/'.$capture['id'].'/evidence', ['idempotency_key' => (string) Str::uuid(), 'image' => $file], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['cash']['id'], 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '0', 'expected_total' => '10', 'received_amount' => '10', 'payment_method_id' => $method['id'], 'method_revision' => 1, 'payment_reference' => 'DEMO', 'evidence_id' => $evidence['id']])->assertCreated();
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.terms.limits.payment_storage_mb.limit', 1)->assertJsonPath('data.payment_usage.payment_storage_mb', 1)->assertJsonMissingPath('data.payment_evidence');
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('payment_evidence_links', 1);
    }

    public function test_cloud_verification_requires_electronic_payments_but_not_photos_and_is_not_legacy(): void
    {
        $this->user();
        $this->login();
        $body = [...$this->planData(), 'payment_capabilities' => ['verification']];
        $this->sendCloud('POST', 'plans', $body)->assertUnprocessable();
        $this->assertDatabaseCount('cloud_plans', 0);
        $this->sendCloud('POST', 'plans', [...$body, 'payment_capabilities' => ['verification', 'manual_electronic']])->assertCreated();
        $this->assertSame(['verification', 'manual_electronic'], CloudPlanVersion::firstOrFail()->conditions['payment_capabilities']);
        $this->assertNotContains('verification', CloudPaymentCapabilities::LEGACY);
        $this->assertNotContains('evidence', CloudPlanVersion::firstOrFail()->conditions['payment_capabilities']);
    }

    public function test_cloud_capture_plan_requires_evidence_without_granting_future_legacy_features(): void
    {
        $this->user();
        $this->login();
        $body = [...$this->planData(), 'payment_capabilities' => ['capture_qr']];
        $this->sendCloud('POST', 'plans', $body)->assertUnprocessable();
        $this->assertDatabaseCount('cloud_plans', 0);
        $this->sendCloud('POST', 'plans', [...$body, 'payment_capabilities' => ['capture_qr', 'evidence']])->assertCreated();
        $this->assertSame(['capture_qr', 'evidence'], CloudPlanVersion::firstOrFail()->conditions['payment_capabilities']);
        $this->assertNotContains('capture_qr', CloudPaymentCapabilities::LEGACY);
        $this->assertNotContains('evidence', CloudPaymentCapabilities::LEGACY);
    }

    public function test_cloud_capture_device_capacity_counts_only_valid_auxiliary_links_and_preserves_history(): void
    {
        config(['payments.capture_public_url' => 'http://192.168.1.4:5198']);
        $work = $this->commercialOperationWork('capture-device-cloud@example.test');
        $this->user();
        $this->login();
        $plan = $this->subscriptionPlan(['modules' => ['pos', 'cash'], 'payment_capabilities' => ['evidence', 'capture_devices'], 'payment_capture_device_limit' => 1, 'payment_capture_device_unlimited' => false]);
        $path = 'companies/'.$work['owner']->tenant_id;
        $this->sendCloud('POST', $path.'/subscription', $this->subscriptionData($plan))->assertCreated();
        $this->actingAs($work['owner'], 'web');
        $body = ['cash_session_id' => $work['cash']['id'], 'lease_minutes' => 60];
        $a = $this->postJson('/api/v1/capture-devices/pairing', [...$body, 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
        $b = $this->postJson('/api/v1/capture-devices/pairing', [...$body, 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
        $first = parse_url($a['url']);
        $second = parse_url($b['url']);
        $firstBody = ['idempotency_key' => (string) Str::uuid(), 'secret' => $first['fragment'], 'name' => 'Telefono privado A'];
        $secondBody = ['idempotency_key' => (string) Str::uuid(), 'secret' => $second['fragment'], 'name' => 'Telefono privado B'];
        $this->postJson('/api/v1/capture-public/pair/'.basename($first['path']), $firstBody)->assertCreated();
        $this->postJson('/api/v1/capture-public/pair/'.basename($second['path']), $secondBody)->assertConflict();
        $this->assertDatabaseCount('payment_capture_devices', 1);
        $license = $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.payment_usage.payment_capture_device', 1)->assertJsonPath('data.terms.limits.payment_capture_device.limit', 1);
        $this->assertStringNotContainsString('Telefono privado', $license->getContent());
        $this->actingAs($work['owner'], 'web');
        $device = DB::table('payment_capture_devices')->first();
        $this->postJson('/api/v1/capture-devices/'.$device->id.'/revoke', ['idempotency_key' => (string) Str::uuid()])->assertOk();
        $this->postJson('/api/v1/capture-public/pair/'.basename($second['path']), $secondBody)->assertCreated();
        $this->assertDatabaseCount('payment_capture_devices', 2);
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.payment_usage.payment_capture_device', 1);
        DB::table('cash_sessions')->where('id', $work['cash']['id'])->update(['status' => 'closed']);
        $this->sendCloud('GET', $path.'/license')->assertOk()->assertJsonPath('data.payment_usage.payment_capture_device', 0);
        $this->assertDatabaseCount('payment_capture_devices', 2);
        $this->assertDatabaseCount('payments', 0);
    }

    public static function supportDurations(): array
    {
        return [[15], [30], [60]];
    }

    #[DataProvider('supportDurations')]
    public function test_support_authorization_duration_ends_at_the_exact_server_boundary(int $minutes): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-01T12:00:00Z'));
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $owner = $this->restaurant('duration-owner@example.test', 'Duracion soporte');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $tech = $this->user('operator');
        $ticket = SupportTicket::create(['tenant_id' => $owner->tenant_id, 'branch_id' => $branch, 'requested_by' => $owner->id, 'public_id' => (string) Str::uuid(), 'subject' => 'Caso temporal', 'category' => 'technical', 'priority' => 'normal', 'status' => 'open', 'revision' => 1, 'assigned_to' => $tech->id]);
        $start = now()->toImmutable();
        $grant = $this->actingAs($owner, 'web')->postJson('/api/v1/support/tickets/'.$ticket->id.'/authorizations', ['kind' => 'grant', 'revision' => 1, 'minutes' => $minutes, 'reason' => 'Comprobar vencimiento exacto', 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $this->assertTrue(SupportAuthorization::findOrFail($grant)->expires_at->equalTo($start->addMinutes($minutes)));
        $path = 'support/tickets/'.$ticket->id.'/authorizations/'.$grant.'/diagnostics';
        $this->travelTo($start->addMinutes($minutes)->subSecond());
        $this->login();
        $this->sendCloud('GET', $path)->assertOk();
        $this->travelTo($start->addMinutes($minutes));
        $this->sendCloud('GET', $path)->assertForbidden();
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_support_authorization_is_scoped_temporary_revocable_and_not_impersonation(): void
    {
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $owner = $this->restaurant('grant-owner@example.test', 'Autorizacion');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $id = $this->actingAs($owner, 'web')->postJson('/api/v1/support/tickets', ['branch_id' => $branch, 'subject' => 'Diagnostico limitado', 'category' => 'technical', 'priority' => 'normal', 'body' => 'Revisar configuracion', 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data.ticket_id');
        $technician = $this->user('operator');
        $this->login();
        $this->sendCloud('POST', 'support/tickets/'.$id, ['kind' => 'assign', 'revision' => 1, 'body' => 'Tomo el caso', 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $dto = ['kind' => 'grant', 'revision' => 2, 'minutes' => 15, 'reason' => 'Revisar configuracion de cocina', 'idempotency_key' => (string) Str::uuid()];
        $url = '/api/v1/support/tickets/'.$id.'/authorizations';
        $grant = $this->actingAs($owner, 'web')->postJson($url, $dto)->assertCreated()->json('data.id');
        $this->actingAs($owner, 'web')->postJson($url, $dto)->assertCreated()->assertJsonPath('data.id', $grant);
        $this->assertDatabaseCount('support_authorizations', 1);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.effective', true);
        $diagnostics = 'support/tickets/'.$id.'/authorizations/'.$grant.'/diagnostics';
        $this->sendCloud('GET', $diagnostics)->assertOk()->assertJsonPath('data.branch_id', $branch)->assertJsonPath('data.scope', 'technical_summary')->assertJsonMissingPath('data.orders')->assertJsonMissingPath('data.users')->assertJsonMissingPath('data.payments');
        $this->assertNull(auth('web')->user());
        $this->sendCloud('GET', 'me')->assertOk()->assertJsonPath('data.id', $technician->id);
        $this->assertSame(1, CloudAuditLog::where('action', 'cloud.support.diagnostics.read')->count());
        $this->travel(16)->minutes();
        $this->sendCloud('GET', $diagnostics)->assertForbidden();
        $this->travelBack();
        $revoke = ['kind' => 'revoke', 'revision' => 3, 'grant_id' => $grant, 'reason' => 'Diagnostico finalizado', 'idempotency_key' => (string) Str::uuid()];
        $this->actingAs($owner, 'web')->postJson($url, $revoke)->assertCreated();
        $this->actingAs($owner, 'web')->postJson($url, $revoke)->assertCreated();
        $this->sendCloud('GET', $diagnostics)->assertForbidden();
        $this->assertDatabaseCount('support_events', 4);
        $second = $this->actingAs($owner, 'web')->postJson($url, ['kind' => 'grant', 'revision' => 4, 'minutes' => 15, 'reason' => 'Segunda revision tecnica', 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $this->sendCloud('POST', 'support/tickets/'.$id, ['kind' => 'state', 'status' => 'resolved', 'revision' => 5, 'body' => 'Revision terminada', 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $this->assertNotNull(SupportAuthorization::findOrFail($second)->revoked_at);
        $this->actingAs($owner, 'web')->postJson('/api/v1/support/tickets/'.$id, ['kind' => 'reopen', 'revision' => 6, 'body' => 'Nueva incidencia', 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $this->sendCloud('GET', 'support/tickets/'.$id.'/authorizations/'.$second.'/diagnostics')->assertForbidden();
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_support_authorization_revalidates_grantor_permissions_branch_and_technician(): void
    {
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $owner = $this->restaurant('grant-scope@example.test', 'Scopes');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $tech = $this->user('operator');
        $ticket = SupportTicket::create(['tenant_id' => $owner->tenant_id, 'branch_id' => $branch, 'requested_by' => $owner->id, 'public_id' => (string) Str::uuid(), 'subject' => 'Caso', 'category' => 'technical', 'priority' => 'normal', 'status' => 'open', 'revision' => 1, 'assigned_to' => $tech->id]);
        $dto = ['kind' => 'grant', 'revision' => 1, 'minutes' => 30, 'reason' => 'Revision tecnica autorizada', 'idempotency_key' => (string) Str::uuid()];
        $url = '/api/v1/support/tickets/'.$ticket->id.'/authorizations';
        $grant = $this->actingAs($owner, 'web')->postJson($url, $dto)->assertCreated()->json('data.id');
        $this->login();
        $diagnostics = 'support/tickets/'.$ticket->id.'/authorizations/'.$grant.'/diagnostics';
        $this->sendCloud('GET', $diagnostics)->assertOk();
        $permission = DB::table('permissions')->where('key', 'support.authorize')->value('id');
        DB::table('role_permission')->where('role_id', $owner->role_id)->where('permission_id', $permission)->delete();
        $this->sendCloud('GET', $diagnostics)->assertForbidden();
        DB::table('role_permission')->insert(['tenant_id' => $owner->tenant_id, 'role_id' => $owner->role_id, 'permission_id' => $permission]);
        DB::table('users')->where('id', $owner->id)->update(['all_branches' => false]);
        DB::table('employee_branches')->where('user_id', $owner->id)->delete();
        $this->sendCloud('GET', $diagnostics)->assertForbidden();
        DB::table('users')->where('id', $owner->id)->update(['all_branches' => true]);
        $ticket->update(['assigned_to' => null]);
        $this->sendCloud('GET', $diagnostics)->assertForbidden();
        $ticket->update(['assigned_to' => $tech->id, 'status' => 'closed']);
        $this->sendCloud('GET', $diagnostics)->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_support_authorization_rejects_cross_tenant_scope_injection_and_privilege_replays(): void
    {
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $owner = $this->restaurant('grant-isolation@example.test', 'Isolation');
        $other = $this->restaurant('grant-other@example.test', 'Other');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $tech = $this->user('operator');
        $ticket = SupportTicket::create(['tenant_id' => $owner->tenant_id, 'branch_id' => $branch, 'requested_by' => $owner->id, 'public_id' => (string) Str::uuid(), 'subject' => 'Caso', 'category' => 'technical', 'priority' => 'normal', 'status' => 'open', 'revision' => 1, 'assigned_to' => $tech->id]);
        $url = '/api/v1/support/tickets/'.$ticket->id.'/authorizations';
        $dto = ['kind' => 'grant', 'revision' => 1, 'minutes' => 15, 'reason' => 'Diagnostico autorizado', 'idempotency_key' => (string) Str::uuid()];
        $this->actingAs($owner, 'web')->postJson($url, [...$dto, 'minutes' => 120])->assertUnprocessable();
        $this->postJson($url, [...$dto, 'scope' => 'payments.write'])->assertUnprocessable();
        $this->postJson($url, [...$dto, 'cloud_user_id' => $tech->id])->assertUnprocessable();
        $this->flushSession();
        Auth::forgetGuards();
        $this->actingAs($other, 'web');
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('company.id', $other->tenant_id);
        $this->postJson($url, $dto)->assertNotFound();
        $this->flushSession();
        Auth::forgetGuards();
        $this->actingAs($owner, 'web')->postJson($url, $dto)->assertCreated();
        $this->postJson($url, [...$dto, 'minutes' => 30])->assertConflict();
        $permission = DB::table('permissions')->where('key', 'support.authorize')->value('id');
        DB::table('role_permission')->where('role_id', $owner->role_id)->where('permission_id', $permission)->delete();
        $this->postJson($url, $dto)->assertForbidden();
        $this->assertDatabaseCount('support_authorizations', 1);
        $this->assertSame(2, $ticket->fresh()->revision);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_commercial_website_only_exposes_authorized_public_plans_and_no_operational_data(): void
    {
        $owner = $this->user();
        $config = app(CommercialWebsite::class)->defaults();
        foreach (['public', 'private', 'inactive', 'DEMO'] as $kind) {
            $root = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $owner->id]);
            CloudPlanVersion::create(['cloud_plan_id' => $root->id, 'revision' => 1, 'schema_version' => 1, 'created_by' => $owner->id, 'reason' => 'Fixture', 'created_at' => now(), 'conditions' => [...$this->planData(), 'name' => $kind, 'state' => $kind === 'inactive' ? 'inactive' : 'active', 'visible' => $kind !== 'private', 'private_secret' => 'NEVER-PUBLISH', 'monthly_price' => '125000.01', 'branch_unlimited' => true]]);
            $config['plan_ids'][] = $root->public_id;
        }
        CloudWebsite::create(['id' => 1, 'revision' => 1, 'draft' => $config, 'published' => $config]);
        $response = $this->getJson('/api/v1/public/website')->assertOk()->assertJsonCount(1, 'plans')->assertJsonPath('plans.0.name', 'public')->assertJsonPath('plans.0.monthly_price', '125000.01')->assertJsonPath('config.brand.primary', '#1769cb')->assertJsonMissingPath('config.plan_ids')->assertJsonMissingPath('config.featured_plan')->assertJsonMissingPath('plans.0.created_by')->assertJsonMissingPath('plans.0.private_secret');
        $this->assertStringNotContainsString('NEVER-PUBLISH', $response->getContent());
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('cloud_subscriptions', 0);
    }

    public function test_commercial_website_drafts_publish_preview_and_permissions_are_independent(): void
    {
        $this->user();
        $this->login();
        $config = app(CommercialWebsite::class)->defaults();
        $original = $config['hero']['title'];
        $config['hero']['title'] = 'Una operacion conectada';
        $dto = ['operation_id' => (string) Str::uuid(), 'revision' => 0, 'kind' => 'save', 'reason' => 'Configurar sitio comercial', 'confirmed' => true, 'config' => $config];
        $this->sendCloud('POST', 'website', [...$dto, 'config' => [...$config, 'unexpected' => 'secret']])->assertUnprocessable();
        $this->sendCloud('POST', 'website', [...$dto, 'config' => [...$config, 'hero' => [...$config['hero'], 'title' => '<script>alert(1)</script>']]])->assertUnprocessable();
        $this->sendCloud('POST', 'website', $dto)->assertOk()->assertJsonPath('data.revision', 1);
        $this->sendCloud('POST', 'website', $dto)->assertOk()->assertJsonPath('data.revision', 1);
        $this->getJson('/api/v1/public/website')->assertOk()->assertJsonPath('config.hero.title', $original);
        $this->sendCloud('GET', 'website/preview')->assertOk()->assertJsonPath('config.hero.title', 'Una operacion conectada');
        $publish = ['operation_id' => (string) Str::uuid(), 'revision' => 1, 'kind' => 'publish', 'reason' => 'Contenido aprobado para publicar', 'confirmed' => true];
        $this->sendCloud('POST', 'website', $publish)->assertOk()->assertJsonPath('data.revision', 2);
        $this->sendCloud('POST', 'website', $publish)->assertOk()->assertJsonPath('data.revision', 2);
        $this->getJson('/api/v1/public/website')->assertOk()->assertJsonPath('config.hero.title', 'Una operacion conectada');
        $this->assertSame(2, CloudAuditLog::where('action', 'cloud.website.command')->count());
        $this->sendCloud('GET', 'website/history')->assertOk()->assertJsonPath('data.0.kind', 'publish');
        $this->sendCloud('GET', 'website/preview?revision=1')->assertOk()->assertJsonPath('config.hero.title', 'Una operacion conectada');
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /', false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('localhost');
    }

    public function test_commercial_lead_consent_spam_dedup_encryption_and_explicit_conversion(): void
    {
        $site = app(CommercialWebsite::class);
        $this->getJson('/api/v1/public/inquiry-challenge')->assertStatus(503);
        $config = $site->defaults();
        $config['legal']['privacy'] = 'PRUEBA AUTOMATIZADA. Politica sintetica, no documento de produccion.';
        $config['legal']['data_policy'] = 'PRUEBA AUTOMATIZADA. Tratamiento sintetico, no documento de produccion.';
        CloudWebsite::create(['id' => 1, 'revision' => 1, 'draft' => $config, 'published' => $config]);
        $token = $this->getJson('/api/v1/public/inquiry-challenge')->assertOk()->json('token');
        sleep(2);
        $dto = ['request_key' => (string) Str::uuid(), 'token' => $token, 'policy_hash' => $site->policy($config), 'name' => 'Cliente Prueba', 'establishment' => 'Restaurante de prueba', 'business_type' => 'pizzeria', 'city' => 'Riohacha', 'department' => 'La Guajira', 'email' => 'lead-private@example.test', 'phone' => '+573001234567', 'branches' => 2, 'message' => 'Solicito informacion', 'consent' => true];
        $this->postJson('/api/v1/public/inquiries', [...$dto, 'website' => 'spam'])->assertUnprocessable();
        $this->postJson('/api/v1/public/inquiries', [...$dto, 'policy_hash' => str_repeat('0', 64)])->assertUnprocessable();
        $this->postJson('/api/v1/public/inquiries', $dto)->assertStatus(202)->assertJsonMissingPath('contact');
        $this->postJson('/api/v1/public/inquiries', $dto)->assertStatus(202);
        $this->assertDatabaseCount('cloud_leads', 1);
        $this->assertStringNotContainsString('lead-private@example.test', DB::table('cloud_leads')->value('contact'));
        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseCount('cloud_subscriptions', 0);
        $this->user();
        $this->login();
        $lead = $this->sendCloud('GET', 'leads')->assertOk()->json('data.0');
        $command = ['operation_id' => (string) Str::uuid(), 'revision' => 1, 'kind' => 'state', 'status' => 'qualified', 'reason' => 'Contacto comercial verificado', 'confirmed' => true];
        $this->sendCloud('POST', 'leads/'.$lead['id'], $command)->assertOk();
        $convert = ['operation_id' => (string) Str::uuid(), 'revision' => 2, 'kind' => 'convert', 'reason' => 'Alta empresarial confirmada', 'confirmed' => true, 'owner_email' => 'new-lead-owner@example.test', 'password' => 'NuevaClaveSegura123!'];
        $this->sendCloud('POST', 'leads/'.$lead['id'], $convert)->assertOk();
        $this->sendCloud('POST', 'leads/'.$lead['id'], $convert)->assertOk();
        $this->assertDatabaseCount('tenants', 1);
        $this->assertDatabaseCount('cloud_subscriptions', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertStringNotContainsString('NuevaClaveSegura123!', CloudAuditLog::where('action', 'cloud.leads.command')->get()->toJson());
    }

    public function test_commercial_lead_history_is_authorized_scoped_paginated_and_excludes_private_receipts(): void
    {
        $this->sendCloud('GET', 'leads/1/history')->assertUnauthorized();
        $actor = $this->user();
        $this->login();
        $lead = CloudLead::create(['request_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'fingerprint' => str_repeat('b', 64), 'challenge_hash' => str_repeat('c', 64), 'contact' => ['name' => 'Contacto privado', 'email' => 'history-private@example.test'], 'business_type' => 'restaurant', 'branches' => 1, 'policy_hash' => str_repeat('d', 64), 'consented_at' => now()]);
        for ($i = 0; $i < 21; $i++) {
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.leads.command', 'context' => ['lead_id' => $lead->id, 'before' => 'new', 'after' => 'contacted', 'reason' => 'Seguimiento '.$i, 'hash' => 'PRIVATE_RECEIPT_SENTINEL', 'operation_id' => (string) Str::uuid()], 'created_at' => now()]);
        }
        CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.leads.command', 'context' => ['lead_id' => $lead->id + 99, 'before' => 'new', 'after' => 'lost', 'reason' => 'OTHER_LEAD_SENTINEL'], 'created_at' => now()]);
        $result = $this->sendCloud('GET', 'leads/'.$lead->id.'/history')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('total', 21)->assertJsonPath('data.0.reason', 'Seguimiento 20')->assertJsonPath('data.0.actor.id', $actor->id)->assertJsonMissingPath('data.0.context')->assertJsonMissingPath('data.0.hash');
        $result->assertDontSee('PRIVATE_RECEIPT_SENTINEL')->assertDontSee('OTHER_LEAD_SENTINEL')->assertDontSee('history-private@example.test');
        $this->assertStringContainsString('no-store', $result->headers->get('Cache-Control'));
        $this->sendCloud('GET', 'leads/'.$lead->id.'/history?page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->sendCloud('GET', 'leads/'.$lead->id.'/history?page=0')->assertUnprocessable();
        $this->sendCloud('GET', 'leads/999999/history')->assertNotFound();
        $this->assertSame(22, CloudAuditLog::where('action', 'cloud.leads.command')->count());
        $this->assertSame(2, CloudAuditLog::where('action', 'cloud.leads.history.view')->count());
        $actor->update(['role' => 'operator']);
        Auth::forgetGuards();
        $this->sendCloud('GET', 'leads/'.$lead->id.'/history')->assertForbidden();
        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseCount('cloud_subscriptions', 0);
    }

    public function test_commercial_public_limits_are_separate_and_operator_cannot_access_private_configuration(): void
    {
        $this->user('operator');
        $this->login();
        $this->sendCloud('GET', 'website')->assertForbidden();
        $this->sendCloud('GET', 'website/preview')->assertForbidden();
        $this->sendCloud('GET', 'leads')->assertForbidden();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/public/inquiries', [])->assertUnprocessable();
        }
        $this->getJson('/api/v1/public/website')->assertOk();
        $this->postJson('/api/v1/public/inquiries', [])->assertStatus(429);
        $this->assertDatabaseCount('cloud_leads', 0);
        $this->assertDatabaseCount('tenants', 0);
    }

    public function test_commercial_public_errors_never_reveal_internal_details_even_with_debug_enabled(): void
    {
        $config = app(CommercialWebsite::class)->defaults();
        CloudWebsite::create(['id' => 1, 'revision' => 1, 'draft' => $config, 'published' => $config]);
        config(['app.debug' => true]);
        CloudWebsite::retrieved(fn () => throw new \RuntimeException('PRIVATE-CREDENTIAL-PATH-NEVER-PUBLISH'));
        $response = $this->getJson('/api/v1/public/website')->assertStatus(503)->assertJsonMissingPath('trace');
        $this->assertStringNotContainsString('PRIVATE-CREDENTIAL-PATH-NEVER-PUBLISH', $response->getContent());
        CloudWebsite::flushEventListeners();
    }

    public function test_commercial_html_contains_approved_seo_and_keeps_private_pages_non_indexable(): void
    {
        $config = app(CommercialWebsite::class)->defaults();
        $config['seo']['indexable'] = true;
        $config['seo']['site_url'] = 'https://commercial-example.test';
        $html = app(CommercialPageController::class)->html('<html><head><title>Old</title><meta name="robots" content="noindex"></head><body><div id="root"></div></body></html>', $config, '/');
        $this->assertStringContainsString('content="index,follow"', $html);
        $this->assertStringContainsString('SoftwareApplication', $html);
        $this->assertStringContainsString('https://commercial-example.test/', $html);
        $this->assertStringContainsString($config['hero']['title'], $html);
        $private = app(CommercialPageController::class)->html('<head></head><div id="root"></div>', $config, '/admin', false);
        $this->assertStringContainsString('noindex,nofollow', $private);
        $this->assertStringNotContainsString('SoftwareApplication', $private);
        $this->get('/assets/.env')->assertNotFound();
    }
}
