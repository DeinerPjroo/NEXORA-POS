<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\BranchAccess;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\InventoryItem;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderEvent;
use App\Models\Role;
use App\Models\SupplierCredit;
use App\Models\SupplierPayable;
use App\Models\SupplierRecovery;
use App\Models\User;
use Carbon\CarbonImmutable;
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

    private function supplierPaymentFixture(): array
    {
        [$order, $data] = $this->payableFixture();
        $payable = $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/payable', $data)->assertCreated()->json('data');
        [$register, $cash, $bank] = app(TenantContext::class)->run($this->owner->tenant_id, fn () => [CashRegister::create(['branch_id' => $this->branch, 'code' => 'PROV', 'name' => 'Caja proveedores', 'is_active' => true])->id, PaymentMethod::where('kind', 'cash')->firstOrFail()->id, PaymentMethod::create(['code' => 'BANK', 'name' => 'Transferencia', 'kind' => 'non_cash', 'is_active' => true])->id]);
        $session = $this->postJson('/api/v1/cash/registers/'.$register.'/open', [...$this->key(), 'currency' => 'COP', 'opening_amount' => '5000'])->assertCreated()->json('data');
        $body = [...$this->key(), 'revision' => 1, 'expected_due' => '1234.56', 'currency' => 'COP', 'amount' => '100.12', 'payment_method_id' => $cash, 'method_revision' => 1, 'cash_session_id' => $session['id'], 'cash_revision' => 1, 'reference' => null, 'reason' => 'Entrega fisica al proveedor', 'confirmed_payment' => true];

        return [$order, $payable, $body, $session, $bank];
    }

    public function test_supplier_payment_cash_and_non_cash_abonos_preserve_debt_and_replay_after_settlement(): void
    {
        [$order, $payable, $cash, $session, $bank] = $this->supplierPaymentFixture();
        $url = '/api/v1/supplier-payables/'.$payable['id'].'/payments';
        $this->getJson('/api/v1/supplier-payables/'.$payable['id'].'/payment-context')->assertOk()->assertJsonPath('data.balance.due', '1234.5600')->assertJsonCount(1, 'data.sessions');
        $payment = $this->postJson($url, $cash)->assertCreated()->assertJsonPath('data.balance_after', '1134.4400')->assertJsonPath('data.method_kind', 'cash')->json('data');
        $this->postJson($url, $cash)->assertCreated()->assertJsonPath('data.id', $payment['id']);
        $this->assertDatabaseHas('cash_sessions', ['id' => $session['id'], 'expected_amount' => '4899.8800', 'revision' => 2]);
        $this->assertDatabaseHas('cash_movements', ['id' => $payment['cash_movement_id'], 'type' => 'expense', 'amount' => '100.1200']);
        $nonCash = [...$cash, ...$this->key(), 'revision' => 2, 'expected_due' => '1134.44', 'amount' => '1134.44', 'payment_method_id' => $bank, 'reference' => 'TRANSFER-001'];
        unset($nonCash['cash_session_id'], $nonCash['cash_revision']);
        $this->postJson($url, $nonCash)->assertCreated()->assertJsonPath('data.cash_movement_id', null)->assertJsonPath('data.balance_after', '0.0000');
        $this->postJson($url, [...$nonCash, ...$this->key(), 'revision' => 3, 'expected_due' => '0', 'amount' => '0.01'])->assertUnprocessable();
        $this->postJson('/api/v1/cash/sessions/'.$session['id'].'/close', [...$this->key(), 'revision' => 2, 'counted_amount' => '4899.88', 'closing_note' => null])->assertOk();
        $this->postJson($url, $cash)->assertCreated();
        $this->getJson('/api/v1/purchase-orders/'.$order['id'].'/payable')->assertOk()->assertJsonPath('data.amount', '1234.5600')->assertJsonPath('data.balance.status', 'paid')->assertJsonPath('data.balance.paid', '1234.5600')->assertJsonPath('data.balance.revision', 3);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data');
        $this->assertDatabaseCount('cash_movements', 1);
        $this->assertDatabaseCount('supplier_payments', 2);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_supplier_payment_rejects_invalid_stale_funds_and_rolls_back_cash_on_audit_failure(): void
    {
        [, $payable, $body, $session, $bank] = $this->supplierPaymentFixture();
        $url = '/api/v1/supplier-payables/'.$payable['id'].'/payments';
        foreach ([['revision' => 2], ['expected_due' => '100'], ['cash_revision' => 2], ['method_revision' => 2], ['currency' => 'USD']] as $change) {
            $this->postJson($url, [...$body, ...$change])->assertConflict();
        }
        foreach ([['amount' => '0'], ['amount' => '0.001'], ['amount' => '1234.57'], ['amount' => 1], ['confirmed_payment' => false], ['tenant_id' => $this->owner->tenant_id]] as $change) {
            $this->postJson($url, [...$body, ...$change])->assertUnprocessable();
        }
        $nonCash = [...$body, 'payment_method_id' => $bank, 'reference' => 'BANK-1'];
        $this->postJson($url, $nonCash)->assertUnprocessable();
        unset($nonCash['cash_session_id'], $nonCash['cash_revision']);
        $this->postJson($url, [...$nonCash, 'reference' => null])->assertUnprocessable();
        app(TenantContext::class)->run($this->owner->tenant_id, fn () => CashSession::findOrFail($session['id'])->update(['expected_amount' => '1']));
        $this->postJson($url, $body)->assertUnprocessable();
        app(TenantContext::class)->run($this->owner->tenant_id, fn () => CashSession::findOrFail($session['id'])->update(['expected_amount' => '5000']));
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'supplier.payment.recorded') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('supplier_payments', 0);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseHas('cash_sessions', ['id' => $session['id'], 'expected_amount' => '5000.0000', 'revision' => 1]);
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $fail = false;
        $this->postJson($url, $body)->assertCreated();
        $this->postJson($url, [...$body, 'amount' => '99'])->assertConflict();
    }

    public function test_supplier_payment_permissions_tenant_branch_and_cash_scope_apply_to_replays(): void
    {
        [, $payable, $body, , $bank] = $this->supplierPaymentFixture();
        $url = '/api/v1/supplier-payables/'.$payable['id'].'/payments';
        $this->postJson($url, $body)->assertCreated();
        $originalRole = $this->owner->role_id;
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Consulta deuda', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['purchases.view', 'catalog.costs', 'payables.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertOk();
        $this->postJson($url, $body)->assertForbidden();
        $role->permissions()->attach(Permission::where('key', 'payables.pay')->value('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->actingAs($this->owner->fresh());
        $this->getJson('/api/v1/supplier-payables/'.$payable['id'].'/payment-context')->assertOk()->assertJsonCount(0, 'data.sessions')->assertJsonCount(1, 'data.methods')->assertJsonPath('data.methods.0.id', $bank);
        $this->postJson($url, $body)->assertForbidden();
        $this->actingAs($this->company('supplier-payment-other@example.test'));
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $body)->assertNotFound();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $body)->assertNotFound();
        $this->assertDatabaseCount('supplier_payments', 1);
    }

    public function test_supplier_payment_rejects_other_branch_foreign_method_and_closed_cash_without_side_effects(): void
    {
        [, $payable, $body, $session] = $this->supplierPaymentFixture();
        $url = '/api/v1/supplier-payables/'.$payable['id'].'/payments';
        $register = app(TenantContext::class)->run($this->owner->tenant_id, function () {
            $branch = Branch::create(['name' => 'Otra sede', 'code' => 'OTRA', 'is_active' => true]);

            return CashRegister::create(['branch_id' => $branch->id, 'code' => 'OTRA', 'name' => 'Otra caja', 'is_active' => true])->id;
        });
        $otherSession = $this->postJson('/api/v1/cash/registers/'.$register.'/open', [...$this->key(), 'currency' => 'COP', 'opening_amount' => '5000'])->assertCreated()->json('data');
        $this->postJson($url, [...$body, 'cash_session_id' => $otherSession['id']])->assertConflict();
        $other = $this->company('payment-method-other@example.test');
        $method = app(TenantContext::class)->run($other->tenant_id, fn () => PaymentMethod::firstOrFail()->id);
        $this->postJson($url, [...$body, 'payment_method_id' => $method])->assertNotFound();
        $this->postJson('/api/v1/cash/sessions/'.$session['id'].'/close', [...$this->key(), 'revision' => 1, 'counted_amount' => '5000', 'closing_note' => null])->assertOk();
        $this->postJson($url, $body)->assertConflict();
        $this->getJson('/api/v1/supplier-payables/'.$payable['id'].'/payment-context')->assertOk()->assertJsonCount(0, 'data.sessions');
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseCount('supplier_payments', 0);
    }

    public function test_payable_report_has_exact_full_filter_totals_pagination_currency_and_recorded_timezone(): void
    {
        [$order, $payable, $payment] = $this->supplierPaymentFixture();
        $this->postJson('/api/v1/supplier-payables/'.$payable['id'].'/payments', $payment)->assertCreated();
        app(TenantContext::class)->run($this->owner->tenant_id, function () use ($order, $payable) {
            $original = PurchaseOrder::findOrFail($order['id']);
            $document = SupplierPayable::findOrFail($payable['id']);
            for ($i = 0; $i < 21; $i++) {
                $copy = $original->replicate();
                $copy->created_at = $original->created_at;
                $copy->save();
                $bill = $document->replicate();
                $bill->created_at = $document->created_at;
                $bill->purchase_order_id = $copy->id;
                $bill->document_number = 'REPORTE-'.$i;
                $bill->document_key = hash('sha256', $bill->document_number);
                $bill->amount = '1.23';
                $bill->due_on = '2026-12-01';
                $bill->timezone = 'America/Bogota';
                $bill->save();
            }
            $copy = $original->replicate();
            $copy->created_at = $original->created_at;
            $copy->save();
            $bill = $document->replicate();
            $bill->created_at = $document->created_at;
            $bill->purchase_order_id = $copy->id;
            $bill->document_number = 'USD-HIST';
            $bill->document_key = hash('sha256', $bill->document_number);
            $bill->currency = 'USD';
            $bill->amount = '2.34';
            $bill->due_on = '2026-12-01';
            $bill->timezone = 'Pacific/Honolulu';
            $bill->save();
        });
        $this->travelTo(CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'));
        $url = '/api/v1/supplier-payables?state=all';
        $response = $this->getJson($url)->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 23)->assertJsonPath('meta.last_page', 2)->assertJsonPath('summary.0.currency', 'COP')->assertJsonPath('summary.0.documents', 22)->assertJsonPath('summary.0.amount', '1260.3900')->assertJsonPath('summary.0.paid', '100.1200')->assertJsonPath('summary.0.due', '1160.2700')->assertJsonPath('summary.0.overdue_documents', 0)->assertJsonPath('summary.1.currency', 'USD')->assertJsonPath('summary.1.due', '2.3400');
        $this->assertArrayNotHasKey('supplier_snapshot', $response->json('data.0'));
        $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('summary', $response->json('summary'));
        $this->getJson('/api/v1/supplier-payables?state=partial')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.balance.due', '1134.4400');
        $this->getJson('/api/v1/supplier-payables?search=reporte-20')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('summary.0.due', '1.2300');
        $this->getJson('/api/v1/supplier-payables?state=paid')->assertOk()->assertJsonCount(0, 'data')->assertJsonCount(0, 'summary');
        $this->travelTo(CarbonImmutable::parse('2026-12-02 06:00:00', 'UTC'));
        $this->getJson('/api/v1/supplier-payables?state=overdue')->assertOk()->assertJsonPath('meta.total', 21)->assertJsonCount(1, 'summary')->assertJsonPath('summary.0.currency', 'COP')->assertJsonPath('summary.0.overdue_documents', 21)->assertJsonPath('summary.0.due', '25.8300');
        $this->getJson('/api/v1/supplier-payables?due_from=2026-12-02&due_to=2026-12-31')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/supplier-payables?due_from=2026-12-31&due_to=2026-12-01')->assertUnprocessable();
        $this->assertDatabaseCount('supplier_payments', 1);
        $this->assertDatabaseCount('cash_movements', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_payable_report_permissions_tenant_and_branch_are_enforced(): void
    {
        [, $payable] = $this->supplierPaymentFixture();
        $url = '/api/v1/supplier-payables';
        $originalRole = $this->owner->role_id;
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Solo compras', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['purchases.view', 'catalog.costs'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertForbidden();
        $role->permissions()->attach(Permission::where('key', 'payables.view')->value('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->company('report-other@example.test'));
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data')->assertJsonCount(0, 'summary');
        $this->getJson($url.'?branch_id='.$this->branch)->assertNotFound();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data')->assertJsonCount(0, 'summary');
        $this->getJson($url.'?branch_id='.$this->branch)->assertNotFound();
        $this->getJson($url.'?state=invalid')->assertUnprocessable();
        $this->assertDatabaseCount('supplier_payables', 1);
    }

    private function creditBody(array $extra = []): array
    {
        return [...$this->key(), 'revision' => 1, 'expected_due' => '1234.56', 'currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'document_number' => 'NC-001', 'document_date' => '2026-12-02', 'amount' => '234.44', 'reason' => 'Nota recibida del proveedor', 'confirmed_credit' => true, ...$extra];
    }

    public function test_supplier_credit_and_payments_share_revision_and_settle_without_rewriting_originals(): void
    {
        [$order, $payable, $payment] = $this->supplierPaymentFixture();
        $base = '/api/v1/supplier-payables/'.$payable['id'];
        $this->postJson($base.'/payments', $payment)->assertCreated();
        $body = $this->creditBody(['revision' => 2, 'expected_due' => '1134.44']);
        $this->getJson($base.'/credit-context')->assertOk()->assertJsonPath('data.balance.revision', 2);
        $credit = $this->postJson($base.'/credits', $body)->assertCreated()->assertJsonPath('data.balance_after', '900.0000')->assertJsonMissingPath('data.document_key')->json('data');
        $this->postJson($base.'/credits', $body)->assertCreated()->assertJsonPath('data.id', $credit['id']);
        $this->postJson($base.'/credits', [...$body, 'amount' => '1'])->assertConflict();
        $this->postJson($base.'/credits', $this->creditBody(['revision' => 3, 'expected_due' => '900', 'amount' => '1', 'document_number' => ' nc-001 ']))->assertConflict();
        $this->postJson($base.'/payments', [...$payment, ...$this->key()])->assertConflict();
        $this->postJson($base.'/payments', [...$payment, ...$this->key(), 'revision' => 3, 'expected_due' => '900', 'amount' => '900', 'cash_revision' => 2])->assertCreated();
        $this->postJson($base.'/credits', $body)->assertCreated();
        $this->getJson('/api/v1/purchase-orders/'.$order['id'].'/payable')->assertOk()->assertJsonPath('data.amount', '1234.5600')->assertJsonPath('data.balance.paid', '1000.1200')->assertJsonPath('data.balance.credited', '234.4400')->assertJsonPath('data.balance.adjusted_amount', '1000.1200')->assertJsonPath('data.balance.due', '0.0000')->assertJsonPath('data.balance.status', 'settled')->assertJsonPath('data.balance.revision', 4);
        $this->getJson('/api/v1/supplier-payables?state=pending')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/supplier-payables?state=paid')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/supplier-payables?state=settled')->assertOk()->assertJsonPath('summary.0.credited', '234.4400')->assertJsonPath('summary.0.paid', '1000.1200');
        $this->getJson($base.'/credits')->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseCount('cash_movements', 2);
        $this->assertDatabaseCount('supplier_payments', 2);
        $this->assertDatabaseCount('supplier_credits', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_supplier_credit_validates_document_limits_and_audit_failure_rolls_back_without_money(): void
    {
        [, $payable] = $this->supplierPaymentFixture();
        $url = '/api/v1/supplier-payables/'.$payable['id'].'/credits';
        foreach ([['revision' => 2], ['expected_due' => '1'], ['currency' => 'USD'], ['expected_timezone' => 'UTC']] as $change) {
            $this->postJson($url, $this->creditBody($change))->assertConflict();
        }
        foreach ([['amount' => '0'], ['amount' => '1.001'], ['amount' => '1234.57'], ['amount' => 1], ['document_number' => ' '], ['document_date' => '2026-02-30'], ['confirmed_credit' => false], ['tenant_id' => $this->owner->tenant_id], ['cash_session_id' => 1], ['supplier_payment_id' => 1]] as $change) {
            $this->postJson($url, $this->creditBody($change))->assertUnprocessable();
        }
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'supplier.credit.recorded') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->creditBody(['amount' => '1234.56']);
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('supplier_credits', 0);
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $fail = false;
        $this->postJson($url, $body)->assertCreated();
        $this->postJson($url, $this->creditBody(['revision' => 2, 'expected_due' => '0', 'amount' => '0.01', 'document_number' => 'OTRA']))->assertUnprocessable();
        $this->getJson('/api/v1/supplier-payables?state=settled')->assertOk()->assertJsonPath('data.0.balance.paid', '0.0000')->assertJsonPath('data.0.balance.credited', '1234.5600');
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseCount('supplier_payments', 0);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_supplier_credit_permissions_tenant_branch_and_append_only_history_are_guarded(): void
    {
        [, $payable] = $this->supplierPaymentFixture();
        $base = '/api/v1/supplier-payables/'.$payable['id'];
        $body = $this->creditBody();
        $credit = $this->postJson($base.'/credits', $body)->assertCreated()->json('data');
        $originalRole = $this->owner->role_id;
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Sin ajustes', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['purchases.view', 'catalog.costs', 'payables.view', 'payables.pay'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($base.'/credits')->assertOk();
        $this->getJson($base.'/credit-context')->assertForbidden();
        $this->postJson($base.'/credits', $body)->assertForbidden();
        $this->actingAs($this->company('credit-other@example.test'));
        $this->getJson($base.'/credits')->assertNotFound();
        $this->postJson($base.'/credits', $body)->assertNotFound();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($base.'/credits')->assertNotFound();
        $this->postJson($base.'/credits', $body)->assertNotFound();
        $this->owner->all_branches = true;
        $this->owner->save();
        app(TenantContext::class)->run($this->owner->tenant_id, function () use ($credit) {
            $this->expectException(\LogicException::class);
            SupplierCredit::findOrFail($credit['id'])->update(['amount' => '1']);
        });
    }

    private function recoveryBody(array $extra = []): array
    {
        return [...$this->key(), 'revision' => 2, 'expected_due' => '0', 'expected_recoverable' => '1234.56', 'currency' => 'COP', 'amount' => '100.12', 'reference' => null, 'reason' => 'Dinero realmente recibido del proveedor', 'confirmed_received' => true, ...$extra];
    }

    public function test_supplier_recovery_cash_uses_historical_method_and_new_session_without_reopening_debt(): void
    {
        [$order, $payable, $data, $session] = $this->supplierPaymentFixture();
        $payment = $this->postJson('/api/v1/supplier-payables/'.$payable['id'].'/payments', [...$data, 'amount' => '1234.56'])->assertCreated()->json('data');
        $this->postJson('/api/v1/cash/sessions/'.$session['id'].'/close', [...$this->key(), 'revision' => 2, 'counted_amount' => '3765.44', 'closing_note' => null])->assertOk();
        $new = $this->postJson('/api/v1/cash/registers/'.$session['cash_register_id'].'/open', [...$this->key(), 'currency' => 'COP', 'opening_amount' => '0'])->assertCreated()->json('data');
        app(TenantContext::class)->run($this->owner->tenant_id, fn () => PaymentMethod::findOrFail($payment['payment_method_id'])->forceFill(['name' => 'Metodo archivado', 'is_active' => false, 'revision' => 2])->save());
        $url = '/api/v1/supplier-payments/'.$payment['id'].'/recoveries';
        $this->getJson('/api/v1/supplier-payments/'.$payment['id'].'/recovery-context')->assertOk()->assertJsonPath('data.remaining.recoverable', '1234.5600')->assertJsonPath('data.payment.method_name', $payment['method_name']);
        $body = $this->recoveryBody(['cash_session_id' => $new['id'], 'cash_revision' => 1]);
        $recovery = $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.method_name', $payment['method_name'])->assertJsonPath('data.recoverable_after', '1134.4400')->json('data');
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.id', $recovery['id']);
        $this->postJson($url, [...$body, 'amount' => '1'])->assertConflict();
        $this->postJson($url, [...$body, ...$this->key(), 'revision' => 3, 'expected_recoverable' => '1134.44', 'cash_revision' => 2, 'amount' => '1134.44'])->assertCreated();
        $this->getJson('/api/v1/purchase-orders/'.$order['id'].'/payable')->assertOk()->assertJsonPath('data.balance.due', '0.0000')->assertJsonPath('data.balance.paid', '1234.5600')->assertJsonPath('data.balance.recovered', '1234.5600')->assertJsonPath('data.balance.net_paid', '0.0000')->assertJsonPath('data.balance.status', 'paid')->assertJsonPath('data.balance.revision', 4);
        $this->postJson($url, $this->recoveryBody(['revision' => 4, 'expected_recoverable' => '0', 'amount' => '0.01', 'cash_session_id' => $new['id'], 'cash_revision' => 3]))->assertUnprocessable();
        $this->postJson('/api/v1/cash/sessions/'.$new['id'].'/close', [...$this->key(), 'revision' => 3, 'counted_amount' => '1234.56', 'closing_note' => null])->assertOk();
        $this->postJson($url, $body)->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/supplier-payables?state=paid')->assertOk()->assertJsonPath('summary.0.recovered', '1234.5600')->assertJsonPath('summary.0.net_paid', '0.0000');
        $this->getJson('/api/v1/supplier-payables/'.$payable['id'].'/payments')->assertOk()->assertJsonPath('data.0.recoverable', '0.0000');
        $this->assertDatabaseHas('cash_movements', ['id' => $recovery['cash_movement_id'], 'type' => 'income', 'amount' => '100.1200']);
        $this->assertDatabaseHas('supplier_payments', ['id' => $payment['id'], 'amount' => '1234.5600']);
        $this->assertDatabaseCount('cash_movements', 3);
        $this->assertDatabaseCount('supplier_payments', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_supplier_recovery_non_cash_validates_remaining_and_audit_failure_is_atomic(): void
    {
        [, $payable, $data, $session, $bank] = $this->supplierPaymentFixture();
        unset($data['cash_session_id'], $data['cash_revision']);
        $payment = $this->postJson('/api/v1/supplier-payables/'.$payable['id'].'/payments', [...$data, 'amount' => '1234.56', 'payment_method_id' => $bank, 'reference' => 'PAGO-1'])->assertCreated()->json('data');
        $url = '/api/v1/supplier-payments/'.$payment['id'].'/recoveries';
        $body = $this->recoveryBody(['reference' => 'REINTEGRO-1']);
        foreach ([['revision' => 1], ['expected_due' => '1'], ['expected_recoverable' => '1'], ['currency' => 'USD']] as $change) {
            $this->postJson($url, [...$body, ...$change])->assertConflict();
        }
        foreach ([['amount' => '0'], ['amount' => '0.001'], ['amount' => '1234.57'], ['amount' => 1], ['reference' => null], ['cash_session_id' => $session['id']], ['confirmed_received' => false], ['tenant_id' => $this->owner->tenant_id]] as $change) {
            $this->postJson($url, [...$body, ...$change])->assertUnprocessable();
        }
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'supplier.payment.recovered') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('supplier_recoveries', 0);
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $fail = false;
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.cash_movement_id', null)->assertJsonPath('data.reference', 'REINTEGRO-1');
        $this->postJson($url, $body)->assertCreated();
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseHas('cash_sessions', ['id' => $session['id'], 'expected_amount' => '5000.0000', 'revision' => 1]);
        $this->assertDatabaseHas('supplier_payments', ['id' => $payment['id'], 'reference' => 'PAGO-1', 'amount' => '1234.5600']);
    }

    public function test_supplier_recovery_cash_audit_failure_scope_permissions_and_foreign_session_are_guarded(): void
    {
        [, $payable, $data, $session] = $this->supplierPaymentFixture();
        $payment = $this->postJson('/api/v1/supplier-payables/'.$payable['id'].'/payments', [...$data, 'amount' => '1234.56'])->assertCreated()->json('data');
        $url = '/api/v1/supplier-payments/'.$payment['id'].'/recoveries';
        $body = $this->recoveryBody(['cash_session_id' => $session['id'], 'cash_revision' => 2]);
        $foreignRegister = app(TenantContext::class)->run($this->owner->tenant_id, function () {
            $branch = Branch::create(['code' => 'OTRA', 'name' => 'Otra sede', 'is_active' => true]);

            return CashRegister::create(['branch_id' => $branch->id, 'code' => 'OTRA', 'name' => 'Otra caja', 'is_active' => true])->id;
        });
        $foreignSession = $this->postJson('/api/v1/cash/registers/'.$foreignRegister.'/open', [...$this->key(), 'currency' => 'COP', 'opening_amount' => '0'])->assertCreated()->json('data');
        $this->postJson($url, [...$body, 'cash_session_id' => $foreignSession['id'], 'cash_revision' => 1])->assertConflict();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'supplier.payment.recovered') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('supplier_recoveries', 0);
        $this->assertDatabaseCount('cash_movements', 1);
        $this->assertDatabaseHas('cash_sessions', ['id' => $session['id'], 'expected_amount' => '3765.4400', 'revision' => 2]);
        $fail = false;
        $recovery = $this->postJson($url, $body)->assertCreated()->json('data');
        $this->postJson('/api/v1/cash/sessions/'.$session['id'].'/close', [...$this->key(), 'revision' => 3, 'counted_amount' => '3865.56', 'closing_note' => null])->assertOk();
        $this->postJson($url, [...$body, ...$this->key(), 'revision' => 3, 'expected_recoverable' => '1134.44', 'amount' => '1', 'cash_revision' => 3])->assertConflict();
        $this->postJson($url, $body)->assertCreated();
        $originalRole = $this->owner->role_id;
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Sin recuperaciones', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['purchases.view', 'catalog.costs', 'payables.view', 'payables.pay', 'payables.adjust'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertOk();
        $this->postJson($url, $body)->assertForbidden();
        $role->permissions()->attach(Permission::where('key', 'payables.recover')->value('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->actingAs($this->owner->fresh());
        $this->postJson($url, $body)->assertForbidden();
        $this->actingAs($this->company('recovery-other@example.test'));
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $body)->assertNotFound();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $body)->assertNotFound();
        $this->assertDatabaseCount('supplier_recoveries', 1);
        app(TenantContext::class)->run($this->owner->tenant_id, function () use ($recovery) {
            $this->expectException(\LogicException::class);
            SupplierRecovery::findOrFail($recovery['id'])->update(['amount' => '1']);
        });
    }

    private function payableFixture(): array
    {
        [$order, $context] = $this->receivingFixture();
        $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/receipts', $this->receivingBody($context, [$this->item => '0.04']))->assertCreated();

        return [$order, [...$this->key(), 'revision' => 2, 'currency' => 'COP', 'expected_timezone' => $context['timezone'], 'document_number' => 'FAC-001', 'document_date' => '2026-12-01', 'due_on' => '2026-12-31', 'amount' => '1234.56', 'confirmed_document' => true, 'reason' => 'Documento recibido y verificado']];
    }

    public function test_payable_registration_freezes_document_without_stock_or_cash_and_replays_exactly(): void
    {
        [$order, $body] = $this->payableFixture();
        $url = '/api/v1/purchase-orders/'.$order['id'].'/payable';
        $this->getJson($url)->assertOk()->assertJsonPath('data', null);
        $document = $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.amount', '1234.5600')->assertJsonPath('data.supplier_snapshot.name', 'Proveedor original')->assertJsonMissingPath('data.document_key')->json('data');
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.id', $document['id']);
        $this->postJson($url, [...$body, 'amount' => '100'])->assertConflict();
        $this->postJson($url, [...$body, ...$this->key(), 'document_number' => 'OTRO'])->assertConflict();
        $this->getJson($url)->assertOk()->assertJsonPath('data.document_number', 'FAC-001')->assertJsonPath('data.due_on', '2026-12-31');
        $context = $this->getJson('/api/v1/purchase-orders/'.$order['id'].'/receipt-context')->assertOk()->json('data');
        $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/receipts', $this->receivingBody($context, [$this->item => '0.06', $this->unit => '1']))->assertCreated();
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.order_revision', 2);
        $this->assertDatabaseCount('supplier_payables', 1);
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertDatabaseHas('purchase_orders', ['id' => $order['id'], 'base_total' => '0.0200']);
        foreach (['payments', 'sales', 'cash_movements', 'inventory_item_costs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        app(TenantContext::class)->run($this->owner->tenant_id, function () use ($document) {
            $this->expectException(\LogicException::class);
            SupplierPayable::findOrFail($document['id'])->update(['amount' => '1']);
        });
    }

    public function test_payable_rejects_stale_invalid_duplicate_documents_and_rolls_back_audit_failure(): void
    {
        [$order, $body] = $this->payableFixture();
        $url = '/api/v1/purchase-orders/'.$order['id'].'/payable';
        foreach ([['revision' => 1], ['currency' => 'USD'], ['expected_timezone' => 'UTC']] as $change) {
            $this->postJson($url, [...$body, ...$change])->assertConflict();
        }
        foreach ([['amount' => '0'], ['amount' => '1.001'], ['amount' => '-1'], ['amount' => 100], ['due_on' => '2026-11-30'], ['document_date' => '2026-02-30'], ['confirmed_document' => false], ['tenant_id' => $this->owner->tenant_id]] as $change) {
            $this->postJson($url, [...$body, ...$change])->assertUnprocessable();
        }
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'purchase.payable.registered') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('supplier_payables', 0);
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $fail = false;
        $this->postJson($url, $body)->assertCreated();
        [$second, $duplicate] = $this->payableFixture();
        $this->postJson('/api/v1/purchase-orders/'.$second['id'].'/payable', [...$duplicate, 'document_number' => ' fac-001 '])->assertConflict();
        $this->assertDatabaseCount('supplier_payables', 1);
        [$unreceived] = $this->receivingFixture();
        $this->postJson('/api/v1/purchase-orders/'.$unreceived['id'].'/payable', [...$body, ...$this->key(), 'revision' => 1])->assertConflict();
    }

    public function test_payable_permissions_tenant_and_branch_access_are_enforced_even_on_replay(): void
    {
        [$order, $body] = $this->payableFixture();
        $url = '/api/v1/purchase-orders/'.$order['id'].'/payable';
        $this->postJson($url, $body)->assertCreated();
        $originalRole = $this->owner->role_id;
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Compras sin deuda', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['purchases.view', 'catalog.costs'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertForbidden();
        $this->postJson($url, $body)->assertForbidden();
        $role->permissions()->attach(Permission::where('key', 'payables.view')->value('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertOk();
        $this->postJson($url, $body)->assertForbidden();
        $this->actingAs($this->company('payable-other@example.test'));
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $body)->assertNotFound();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $body)->assertNotFound();
        app(TenantContext::class)->run($this->owner->tenant_id, fn () => app(BranchAccess::class)->run($this->owner->fresh(), fn () => $this->assertNull(SupplierPayable::first())));
        $this->assertDatabaseCount('supplier_payables', 1);
    }

    private function receivingFixture(): array
    {
        $order = $this->postJson('/api/v1/purchase-orders', [...$this->key(), ...$this->draft(), 'expected_base_total' => '0.02'])->assertCreated()->json('data');
        $context = $this->getJson('/api/v1/purchase-orders/'.$order['id'].'/receipt-context')->assertOk()->json('data');

        return [$order, $context];
    }

    private function receivingBody(array $context, array $quantities): array
    {
        $items = [];
        foreach ($context['lines'] as $line) {
            if (isset($quantities[$line['inventory_item_id']])) {
                $items[] = ['purchase_order_line_id' => $line['id'], 'quantity' => $quantities[$line['inventory_item_id']], 'expected_remaining' => $line['remaining_quantity'], 'stock_revision' => $line['stock_revision'], 'expected_stock_quantity' => $line['stock_quantity']];
            }
        }

        return [...$this->key(), 'revision' => $context['revision'], 'reference' => 'ENT-01', 'reason' => 'Recepcion fisica confirmada', 'confirmed_received' => true, 'accept_unassigned_stock' => true, 'items' => $items];
    }

    public function test_purchase_receipt_lot_verification_is_atomic_and_replay_does_not_duplicate_stock(): void
    {
        [$order, $context] = $this->receivingFixture();
        $url = '/api/v1/purchase-orders/'.$order['id'].'/receipts';
        $body = $this->receivingBody($context, [$this->item => '0.04']);
        $body['expected_timezone'] = $context['timezone'];
        $body['accept_unassigned_stock'] = false;
        $body['items'][0]['lot'] = ['code' => 'COMPRA-01', 'expires_on' => null, 'assign_verified' => true];
        $this->postJson($url, [...$body, 'expected_timezone' => 'UTC'])->assertConflict();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.lot.stock_recorded') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertServerError();
        foreach (['inventory_movements', 'inventory_lot_receipts', 'inventory_lot_balances', 'purchase_receipts', 'purchase_order_events'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $fail = false;
        $response = $this->postJson($url, $body)->assertCreated();
        $this->postJson($url, $body)->assertCreated();
        $line = $response->json('data.lines.0');
        $this->assertSame($line['inventory_movement_id'], $line['lot_receipt']['inventory_movement_id']);
        $this->assertSame($line['inventory_lot_receipt_id'], $line['lot_receipt']['id']);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('inventory_lot_receipts', 1);
        $this->assertDatabaseCount('inventory_lot_events', 1);
        $this->assertDatabaseHas('inventory_balances', ['inventory_item_id' => $this->item, 'quantity' => '0.0400', 'revision' => 2]);
        $this->assertDatabaseHas('inventory_lot_balances', ['quantity' => '0.0400']);
    }

    public function test_purchase_receipt_unverified_lot_requires_explicit_unassigned_stock_acceptance(): void
    {
        [$order, $context] = $this->receivingFixture();
        $url = '/api/v1/purchase-orders/'.$order['id'].'/receipts';
        $body = $this->receivingBody($context, [$this->item => '0.04']);
        $body['expected_timezone'] = $context['timezone'];
        $body['items'][0]['lot'] = ['code' => 'PENDIENTE', 'expires_on' => '2020-01-01', 'assign_verified' => false];
        $this->postJson($url, [...$body, 'accept_unassigned_stock' => false])->assertUnprocessable();
        $this->postJson($url, $body)->assertCreated();
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('inventory_lot_balances', 0);
        $this->assertDatabaseHas('inventory_lot_receipts', ['lot_code' => 'PENDIENTE', 'expires_on' => '2020-01-01']);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '0.0400', 'revision' => 1]);
    }

    public function test_purchase_receipt_partial_complete_and_replay_update_stock_once_and_block_cancellation(): void
    {
        [$order, $context] = $this->receivingFixture();
        $path = '/api/v1/purchase-orders/'.$order['id'];
        $first = $this->receivingBody($context, [$this->item => '0.04']);
        $this->postJson($path.'/receipts', $first)->assertCreated();
        $this->postJson($path.'/receipts', $first)->assertCreated();
        $this->getJson($path)->assertOk()->assertJsonPath('data.status', 'partially_received')->assertJsonPath('data.state_revision', 2)->assertJsonPath('data.receipt_progress.0.remaining_quantity', '0.0600');
        $this->postJson($path.'/cancel', [...$this->key(), 'revision' => 2, 'reason' => 'No permitido tras recepcion'])->assertConflict();
        $context = $this->getJson($path.'/receipt-context')->assertOk()->json('data');
        $this->postJson($path.'/receipts', $this->receivingBody($context, [$this->item => '0.06', $this->unit => '1']))->assertCreated();
        $this->postJson($path.'/receipts', $first)->assertCreated();
        $this->getJson($path)->assertOk()->assertJsonPath('data.status', 'received')->assertJsonPath('data.state_revision', 3)->assertJsonPath('data.base_total', '0.0200')->assertJsonPath('data.receipt_progress.0.remaining_quantity', '0.0000');
        $this->getJson($path.'/receipts')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($path.'/receipt-context')->assertConflict();
        $this->assertDatabaseHas('inventory_balances', ['inventory_item_id' => $this->item, 'quantity' => '0.1000']);
        $this->assertDatabaseHas('inventory_balances', ['inventory_item_id' => $this->unit, 'quantity' => '1.0000']);
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertDatabaseCount('purchase_receipts', 2);
        $this->assertDatabaseCount('purchase_receipt_lines', 3);
        $zone = $this->owner->tenant()->firstOrFail()->timezone;
        $day = now($zone)->format('Y-m-d');
        $report = $this->getJson('/api/v1/inventory/movements/report?branch_id='.$this->branch.'&from='.$day.'&to='.$day.'&kind=purchase&expected_timezone='.urlencode($zone))->assertOk()->assertJsonCount(3, 'data')->json();
        $this->assertStringContainsString('Compra #'.$order['id'], $report['data'][0][11]);

        foreach (['inventory_item_costs', 'inventory_lot_receipts', 'payments', 'sales'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_purchase_receipt_rejects_excess_fraction_stale_stock_and_rolls_back_audit_failure(): void
    {
        [$order, $context] = $this->receivingFixture();
        $url = '/api/v1/purchase-orders/'.$order['id'].'/receipts';
        $this->postJson($url, $this->receivingBody($context, [$this->item => '0.2']))->assertUnprocessable();
        $this->postJson($url, $this->receivingBody($context, [$this->unit => '0.5']))->assertUnprocessable();
        $body = $this->receivingBody($context, [$this->item => '0.04']);
        $this->postJson($url, [...$body, 'confirmed_received' => false])->assertUnprocessable();
        $this->postJson($url, [...$body, 'accept_unassigned_stock' => false])->assertUnprocessable();
        $foreignLine = $body;
        $foreignLine['items'][0]['purchase_order_line_id'] = 999999;
        $this->postJson($url, $foreignLine)->assertNotFound();
        $batch = $this->receivingBody($context, [$this->item => '0.04', $this->unit => '1']);
        $batch['items'][1]['expected_stock_quantity'] = '99';
        $this->postJson($url, $batch)->assertConflict();
        $this->assertDatabaseCount('purchase_receipts', 0);
        $this->assertDatabaseCount('purchase_order_events', 0);
        $this->assertDatabaseCount('inventory_balances', 0);
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/movements', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'expected_quantity' => '0', 'quantity' => '1', 'direction' => 'in', 'reason' => 'Recepcion manual verificada'])->assertOk();
        $this->postJson($url, $body)->assertConflict();
        $this->assertDatabaseCount('purchase_order_events', 0);
        $this->assertDatabaseCount('purchase_receipts', 0);
        $context = $this->getJson('/api/v1/purchase-orders/'.$order['id'].'/receipt-context')->assertOk()->json('data');
        $body = $this->receivingBody($context, [$this->item => '0.04']);
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'purchase.order.received') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('purchase_receipts', 0);
        $this->assertDatabaseCount('purchase_receipt_lines', 0);
        $this->assertDatabaseCount('purchase_order_events', 0);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.0000']);
        $fail = false;
        $this->postJson($url, $body)->assertCreated();
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.0400']);
    }

    public function test_purchase_receipt_rejects_cancelled_orders_and_unauthorized_roles_tenants_and_branches(): void
    {
        [$order, $context] = $this->receivingFixture();
        $path = '/api/v1/purchase-orders/'.$order['id'];
        $body = $this->receivingBody($context, [$this->item => '0.04']);
        $this->postJson($path.'/cancel', [...$this->key(), 'revision' => 1, 'reason' => 'Anulacion autorizada'])->assertOk();
        $this->postJson($path.'/receipts', $body)->assertConflict();
        $originalRole = $this->owner->role_id;
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Sin recepcion', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['purchases.view', 'catalog.costs', 'inventory.view', 'inventory.manage'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($path.'/receipt-context')->assertForbidden();
        $this->postJson($path.'/receipts', $body)->assertForbidden();
        $other = $this->company('receive-other@example.test');
        $this->actingAs($other);
        $this->postJson($path.'/receipts', $body)->assertNotFound();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->postJson($path.'/receipts', $body)->assertNotFound();
        $this->assertDatabaseCount('purchase_receipts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
