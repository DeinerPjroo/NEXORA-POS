<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = $this->company('supplier@example.test');
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
    }

    private function company(string $email): User
    {
        return app(RegisterCompany::class)->execute(['company_name' => 'Proveedores', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => $email, 'password' => 'SeguraNexora123']);
    }

    private function payload(array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'revision' => 0, 'code' => 'PROV-01', 'name' => 'Distribuidora Pizza', 'tax_id' => '900123456', 'contact_name' => 'Contacto', 'phone' => '3001234567', 'email' => 'compras@example.test', 'address' => 'Calle 10', 'notes' => null, 'is_active' => true, 'reason' => 'Registro autorizado', ...$extra];
    }

    public function test_supplier_create_edit_archive_replay_and_code_history(): void
    {
        $body = $this->payload();
        $supplier = $this->postJson('/api/v1/suppliers', $body)->assertCreated()->json('data');
        $this->postJson('/api/v1/suppliers', $body)->assertCreated()->assertJsonPath('data.id', $supplier['id']);
        $this->assertDatabaseCount('suppliers', 1);
        $update = $this->payload(['revision' => 1, 'name' => 'Distribuidora nueva', 'is_active' => false]);
        $url = '/api/v1/suppliers/'.$supplier['id'];
        $this->putJson($url, $update)->assertOk()->assertJsonPath('data.revision', 2);
        $this->putJson($url, $update)->assertOk()->assertJsonPath('data.revision', 2);
        $this->putJson($url, $this->payload(['revision' => 1]))->assertConflict();
        $this->postJson('/api/v1/suppliers', $this->payload())->assertConflict();
        $this->getJson('/api/v1/suppliers?status=inactive&search=PROV-01')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/suppliers?status=active')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($url, $this->payload(['revision' => 2]))->assertOk()->assertJsonPath('data.is_active', true)->assertJsonPath('data.revision', 3);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_supplier_permissions_and_tenant_isolation_apply_to_reads_writes_and_replay(): void
    {
        $body = $this->payload();
        $supplier = $this->postJson('/api/v1/suppliers', $body)->assertCreated()->json('data');
        $url = '/api/v1/suppliers/'.$supplier['id'];
        $this->postJson('/api/v1/suppliers', $this->payload(['tenant_id' => $this->owner->tenant_id]))->assertUnprocessable();
        $reader = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Consulta proveedores', 'is_owner' => false]));
        $reader->permissions()->attach(Permission::where('key', 'suppliers.view')->value('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $reader->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertOk();
        $this->postJson('/api/v1/suppliers', $body)->assertForbidden();
        $this->putJson($url, $this->payload(['revision' => 1]))->assertForbidden();
        $other = $this->company('supplier-other@example.test');
        $this->actingAs($other);
        $this->getJson($url)->assertNotFound();
        $this->putJson($url, $this->payload(['revision' => 1]))->assertNotFound();
        $this->getJson('/api/v1/suppliers')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/suppliers', $this->payload())->assertCreated();
        $this->assertDatabaseCount('suppliers', 2);
    }

    public function test_supplier_audit_failure_rolls_back_and_exact_retry_succeeds(): void
    {
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'supplier.created') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->payload();
        $this->postJson('/api/v1/suppliers', $body)->assertServerError();
        $this->assertDatabaseCount('suppliers', 0);
        $this->assertSame(0, DB::table('idempotency_records')->where('key', $body['idempotency_key'])->count());
        $fail = false;
        $this->postJson('/api/v1/suppliers', $body)->assertCreated();
        $this->postJson('/api/v1/suppliers', [...$body, 'name' => 'Otro nombre'])->assertConflict();
        $this->assertDatabaseCount('suppliers', 1);
    }
}
