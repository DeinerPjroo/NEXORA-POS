<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Permission;
use App\Models\PurchaseOrderEvent;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    private int $item;

    private int $unit;

    private array $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = $this->company('purchase@example.test');
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        [$this->branch, $this->item, $this->unit] = app(TenantContext::class)->run($this->owner->tenant_id, fn () => [Branch::firstOrFail()->id, InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id, InventoryItem::create(['name' => 'Cajas', 'code' => 'CAJA', 'unit' => 'unit'])->id]);
        $this->supplier = ['revision' => 0, 'code' => 'PROV', 'name' => 'Proveedor original', 'tax_id' => null, 'contact_name' => null, 'email' => null, 'phone' => null, 'address' => null, 'notes' => null, 'is_active' => true, 'reason' => 'Alta autorizada'];
        $this->supplier['id'] = $this->postJson('/api/v1/suppliers', [...$this->key(), ...$this->supplier])->assertCreated()->json('data.id');
    }

    private function company(string $email): User
    {
        return app(RegisterCompany::class)->execute(['company_name' => 'Compras', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => $email, 'password' => 'SeguraNexora123']);
    }

    private function key(): array
    {
        return ['idempotency_key' => (string) Str::uuid()];
    }

    private function draft(array $extra = []): array
    {
        return ['branch_id' => $this->branch, 'supplier_id' => $this->supplier['id'], 'supplier_revision' => 1, 'currency' => 'COP', 'reference' => 'COT-01', 'notes' => null, 'reason' => 'Compra cotizada autorizada', 'items' => [['inventory_item_id' => $this->item, 'quantity' => '0.1', 'unit_cost' => '0.05'], ['inventory_item_id' => $this->unit, 'quantity' => '1', 'unit_cost' => '0.005']], ...$extra];
    }

    public function test_purchase_preview_registration_rounding_replay_and_frozen_supplier_do_not_receive_or_pay(): void
    {
        $draft = $this->draft();
        $this->postJson('/api/v1/purchase-orders/preview', $draft)->assertOk()->assertJsonPath('data.base_total', '0.0200')->assertJsonPath('data.lines.0.base_amount', '0.0100')->assertJsonPath('data.lines.1.base_amount', '0.0100');
        $this->assertDatabaseCount('purchase_orders', 0);
        $body = [...$this->key(), ...$draft, 'expected_base_total' => '0.02'];
        $order = $this->postJson('/api/v1/purchase-orders', $body)->assertCreated()->json('data');
        $this->postJson('/api/v1/purchase-orders', $body)->assertCreated()->assertJsonPath('data.id', $order['id']);
        $this->postJson('/api/v1/purchase-orders', [...$body, 'expected_base_total' => '0.03'])->assertConflict();
        $this->putJson('/api/v1/suppliers/'.$this->supplier['id'], [...$this->key(), ...$this->supplier, 'revision' => 1, 'name' => 'Proveedor modificado', 'is_active' => false])->assertOk();
        $this->postJson('/api/v1/purchase-orders', $body)->assertCreated();
        $this->getJson('/api/v1/purchase-orders/'.$order['id'])->assertOk()->assertJsonPath('data.supplier_snapshot.name', 'Proveedor original')->assertJsonPath('data.base_total', '0.0200')->assertJsonCount(2, 'data.lines');
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->assertDatabaseCount('purchase_order_lines', 2);
        foreach (['inventory_movements', 'inventory_balances', 'inventory_item_costs', 'sales', 'payments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_purchase_rejects_stale_supplier_currency_total_invalid_units_and_overflow(): void
    {
        $draft = $this->draft();
        $this->postJson('/api/v1/purchase-orders', [...$this->key(), ...$draft, 'expected_base_total' => '0.01'])->assertConflict();
        $this->postJson('/api/v1/purchase-orders/preview', $this->draft(['currency' => 'USD']))->assertConflict();
        $this->postJson('/api/v1/purchase-orders/preview', $this->draft(['supplier_revision' => 2]))->assertConflict();
        foreach ([['inventory_item_id' => $this->unit, 'quantity' => '0.5', 'unit_cost' => '10'], ['inventory_item_id' => $this->item, 'quantity' => '0', 'unit_cost' => '10'], ['inventory_item_id' => $this->item, 'quantity' => '999999999999999', 'unit_cost' => '999999999999999']] as $line) {
            $this->postJson('/api/v1/purchase-orders/preview', $this->draft(['items' => [$line]]))->assertUnprocessable();
        }
        $this->postJson('/api/v1/purchase-orders/preview', $this->draft(['items' => [$draft['items'][0], $draft['items'][0]]]))->assertUnprocessable();
        $this->postJson('/api/v1/purchase-orders', [...$this->key(), ...$draft, 'expected_base_total' => '0.02', 'tenant_id' => $this->owner->tenant_id])->assertUnprocessable();
        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_purchase_permissions_tenant_branch_and_replay_are_guarded(): void
    {
        $body = [...$this->key(), ...$this->draft(), 'expected_base_total' => '0.02'];
        $order = $this->postJson('/api/v1/purchase-orders', $body)->assertCreated()->json('data');
        $url = '/api/v1/purchase-orders/'.$order['id'];
        $originalRole = $this->owner->role_id;
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Consulta compras', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['purchases.view', 'catalog.costs'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertOk();
        $this->postJson('/api/v1/purchase-orders', $body)->assertForbidden();
        $role->permissions()->detach(Permission::where('key', 'catalog.costs')->value('id'));
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertForbidden();
        $other = $this->company('purchase-other@example.test');
        $this->actingAs($other);
        $this->getJson($url)->assertNotFound();
        $this->postJson('/api/v1/purchase-orders', $body)->assertNotFound();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertNotFound();
        $this->postJson('/api/v1/purchase-orders', $body)->assertNotFound();
    }

    public function test_purchase_audit_failure_rolls_back_all_lines_and_exact_retry_succeeds(): void
    {
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'purchase.order.created') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = [...$this->key(), ...$this->draft(), 'expected_base_total' => '0.02'];
        $this->postJson('/api/v1/purchase-orders', $body)->assertServerError();
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseCount('purchase_order_lines', 0);
        $fail = false;
        $this->postJson('/api/v1/purchase-orders', $body)->assertCreated();
        $this->assertDatabaseCount('purchase_order_lines', 2);
    }

    public function test_purchase_cancellation_is_append_only_idempotent_and_preserves_amounts_and_lines(): void
    {
        $order = $this->postJson('/api/v1/purchase-orders', [...$this->key(), ...$this->draft(), 'expected_base_total' => '0.02'])->assertCreated()->assertJsonPath('data.status', 'registered')->assertJsonPath('data.state_revision', 1)->json('data');
        $url = '/api/v1/purchase-orders/'.$order['id'].'/cancel';
        $body = [...$this->key(), 'revision' => 1, 'reason' => 'Cotizacion descartada por administracion'];
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.revision', 2)->assertJsonPath('data.kind', 'cancelled');
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, [...$body, ...$this->key()])->assertConflict();
        $this->postJson($url, [...$body, ...$this->key(), 'revision' => 2])->assertConflict();
        $this->getJson('/api/v1/purchase-orders/'.$order['id'])->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.state_revision', 2)->assertJsonPath('data.base_total', '0.0200')->assertJsonCount(2, 'data.lines')->assertJsonCount(1, 'data.events');
        $this->getJson('/api/v1/purchase-orders?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.status', 'cancelled');
        $this->assertDatabaseHas('purchase_orders', ['id' => $order['id'], 'revision' => 1, 'base_total' => '0.0200']);
        $this->assertDatabaseCount('purchase_order_events', 1);
        $this->assertDatabaseCount('purchase_order_lines', 2);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_purchase_cancellation_requires_permission_scope_revision_reason_and_atomic_audit(): void
    {
        $order = $this->postJson('/api/v1/purchase-orders', [...$this->key(), ...$this->draft(), 'expected_base_total' => '0.02'])->assertCreated()->json('data');
        $url = '/api/v1/purchase-orders/'.$order['id'].'/cancel';
        $body = [...$this->key(), 'revision' => 1, 'reason' => 'Anulacion autorizada'];
        $this->postJson($url, [...$body, 'reason' => ''])->assertUnprocessable();
        $this->postJson($url, [...$body, 'revision' => 2])->assertConflict();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'purchase.order.cancelled') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('purchase_order_events', 0);
        $fail = false;
        $this->postJson($url, $body)->assertOk();
        $originalRole = $this->owner->role_id;
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Gestor sin anulacion', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['purchases.view', 'purchases.manage', 'catalog.costs'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->postJson($url, $body)->assertForbidden();
        $other = $this->company('cancel-other@example.test');
        $this->actingAs($other);
        $this->postJson($url, $body)->assertNotFound();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->postJson($url, $body)->assertNotFound();
    }

    public function test_purchase_cancellation_rejects_any_later_operational_event(): void
    {
        $order = $this->postJson('/api/v1/purchase-orders', [...$this->key(), ...$this->draft(), 'expected_base_total' => '0.02'])->assertCreated()->json('data');
        // Fixture del contrato de estado, no una recepcion fisica implementada.
        app(TenantContext::class)->run($this->owner->tenant_id, fn () => PurchaseOrderEvent::create(['branch_id' => $this->branch, 'purchase_order_id' => $order['id'], 'actor_id' => $this->owner->id, 'revision' => 2, 'kind' => 'operation_recorded', 'reason' => 'Evento de prueba', 'created_at' => now()]));
        $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/cancel', [...$this->key(), 'revision' => 2, 'reason' => 'Intento de anulacion'])->assertConflict();
        $this->assertDatabaseCount('purchase_order_events', 1);
        $this->assertDatabaseHas('purchase_orders', ['base_total' => '0.0200']);
    }
}
