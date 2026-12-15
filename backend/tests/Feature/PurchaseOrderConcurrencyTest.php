<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\InventoryItem;
use App\Models\PaymentMethod;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class PurchaseOrderConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_supplier_recovery_concurrency_caps_original_payment_and_excludes_closed_cash(): void
    {
        $this->recoveryRace(false);
    }

    public function test_supplier_restricted_recovery_concurrency_preserves_one_session_and_recovery(): void
    {
        $this->recoveryRace(true);
    }

    private function recoveryRace(bool $restricted): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Recuperaciones SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'supplier-recovery-sql@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        [$payable, $register, $cash] = app(TenantContext::class)->run($actor->tenant_id, function () use ($actor) {
            $branch = Branch::firstOrFail();
            $supplier = Supplier::create(['code' => 'PROV', 'name' => 'Proveedor', 'revision' => 1, 'is_active' => true]);
            $snapshot = ['code' => 'PROV', 'name' => 'Proveedor'];
            $order = PurchaseOrder::create(['branch_id' => $branch->id, 'supplier_id' => $supplier->id, 'actor_id' => $actor->id, 'supplier_revision' => 1, 'revision' => 1, 'supplier_snapshot' => $snapshot, 'currency' => 'COP', 'reason' => 'Fixture aislado', 'base_total' => '10', 'calculation_version' => 1, 'created_at' => now()]);
            $payable = SupplierPayable::create(['branch_id' => $branch->id, 'supplier_id' => $supplier->id, 'purchase_order_id' => $order->id, 'actor_id' => $actor->id, 'order_revision' => 1, 'revision' => 1, 'document_number' => 'FACT-SQL', 'document_key' => hash('sha256', 'FACT-SQL'), 'document_date' => '2026-12-01', 'due_on' => '2026-12-31', 'timezone' => 'America/Bogota', 'currency' => 'COP', 'amount' => '10', 'supplier_snapshot' => $snapshot, 'reason' => 'Fixture aislado', 'confirmed_document' => true, 'created_at' => now()]);

            return [$payable->id, CashRegister::create(['branch_id' => $branch->id, 'code' => 'SQL', 'name' => 'Caja SQL', 'is_active' => true])->id, PaymentMethod::where('kind', 'cash')->firstOrFail()->id];
        });
        $session = $this->postJson('/api/v1/cash/registers/'.$register.'/open', ['idempotency_key' => (string) Str::uuid(), 'currency' => 'COP', 'opening_amount' => '10'])->assertCreated()->json('data');
        $payment = $this->postJson('/api/v1/supplier-payables/'.$payable.'/payments', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'expected_due' => '10', 'currency' => 'COP', 'amount' => '10', 'payment_method_id' => $cash, 'method_revision' => 1, 'cash_session_id' => $session['id'], 'cash_revision' => 1, 'reference' => null, 'reason' => 'Pago confirmado', 'confirmed_payment' => true])->assertCreated()->json('data');
        if ($restricted) {
            $this->postJson('/api/v1/cash/sessions/'.$session['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'counted_amount' => '0'])->assertOk();
            $opening = ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '0', 'currency' => 'COP', 'completion_payment_id' => $payment['id'], 'completion_payment_revision' => 2, 'completion_expected_recoverable' => '10', 'completion_mode' => 'supplier_recover', 'completion_reason' => 'Recibir recuperacion previa', 'completion_confirmed' => true];
            $open = ['operation' => 'cash.open', 'actor_id' => $actor->id, 'resource_id' => $register, 'data' => $opening];
            $results = $this->race([$open, [...$open, 'data' => [...$opening, 'idempotency_key' => (string) Str::uuid()]]]);
            $accepted = array_column($results, 'accepted');
            sort($accepted);
            $this->assertSame([false, true], $accepted);
            $session = ['id' => $results[$results[0]['accepted'] ? 0 : 1]['id']];
            $this->assertDatabaseCount('cash_sessions', 2);
        }
        $data = ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'expected_due' => '0', 'expected_recoverable' => '10', 'currency' => 'COP', 'amount' => '6', 'cash_session_id' => $session['id'], 'cash_revision' => $restricted ? 1 : 2, 'reference' => null, 'reason' => 'Dinero recibido realmente', 'confirmed_received' => true];
        $job = ['operation' => 'supplier.recover', 'actor_id' => $actor->id, 'resource_id' => $payment['id'], 'data' => $data];
        $other = [...$job, 'data' => [...$data, 'idempotency_key' => (string) Str::uuid()]];
        $accepted = array_column($this->race([$job, $other]), 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = [$job, $other][array_search(true, $accepted, true)];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('supplier_recoveries', 1);
        $last = [...$job, 'data' => [...$data, 'idempotency_key' => (string) Str::uuid(), 'revision' => 3, 'expected_recoverable' => '4', 'amount' => '4', 'cash_revision' => $restricted ? 2 : 3]];
        $close = ['operation' => 'cash.close', 'actor_id' => $actor->id, 'resource_id' => $session['id'], 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => $restricted ? 2 : 3, 'counted_amount' => '6', 'closing_note' => null]];
        $accepted = array_column($this->race([$last, $close]), 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $this->postJson('/api/v1/supplier-payments/'.$payment['id'].'/recoveries', $winner['data'])->assertCreated();
        $this->getJson('/api/v1/supplier-payables?state=paid')->assertOk()->assertJsonPath('data.0.balance.due', '0.0000')->assertJsonPath('data.0.balance.paid', '10.0000')->assertJsonPath('data.0.balance.recovered', $accepted[0] ? '10.0000' : '6.0000');
        $this->assertDatabaseCount('supplier_recoveries', $accepted[0] ? 2 : 1);
        $this->assertDatabaseCount('cash_movements', $accepted[0] ? 3 : 2);
        $this->assertDatabaseCount('supplier_payments', 1);
    }

    public function test_supplier_credit_concurrency_with_payments_and_credits_cannot_reduce_debt_twice(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Ajustes SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'supplier-credit-sql@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        // Fixture financiero aislado: no representa una recepcion fisica real.
        [$payable, $register, $cash] = app(TenantContext::class)->run($actor->tenant_id, function () use ($actor) {
            $branch = Branch::firstOrFail();
            $supplier = Supplier::create(['code' => 'PROV', 'name' => 'Proveedor', 'revision' => 1, 'is_active' => true]);
            $snapshot = ['code' => 'PROV', 'name' => 'Proveedor'];
            $order = PurchaseOrder::create(['branch_id' => $branch->id, 'supplier_id' => $supplier->id, 'actor_id' => $actor->id, 'supplier_revision' => 1, 'revision' => 1, 'supplier_snapshot' => $snapshot, 'currency' => 'COP', 'reason' => 'Fixture aislado', 'base_total' => '10', 'calculation_version' => 1, 'created_at' => now()]);
            $payable = SupplierPayable::create(['branch_id' => $branch->id, 'supplier_id' => $supplier->id, 'purchase_order_id' => $order->id, 'actor_id' => $actor->id, 'order_revision' => 1, 'revision' => 1, 'document_number' => 'FACT-SQL', 'document_key' => hash('sha256', 'FACT-SQL'), 'document_date' => '2026-12-01', 'due_on' => '2026-12-31', 'timezone' => 'America/Bogota', 'currency' => 'COP', 'amount' => '10', 'supplier_snapshot' => $snapshot, 'reason' => 'Fixture aislado', 'confirmed_document' => true, 'created_at' => now()]);

            return [$payable->id, CashRegister::create(['branch_id' => $branch->id, 'code' => 'SQL', 'name' => 'Caja SQL', 'is_active' => true])->id, PaymentMethod::where('kind', 'cash')->firstOrFail()->id];
        });
        $session = $this->postJson('/api/v1/cash/registers/'.$register.'/open', ['idempotency_key' => (string) Str::uuid(), 'currency' => 'COP', 'opening_amount' => '10'])->assertCreated()->json('data');
        $common = ['revision' => 1, 'expected_due' => '10', 'currency' => 'COP', 'amount' => '6', 'reason' => 'Operacion confirmada'];
        $credit = ['operation' => 'supplier.credit', 'actor_id' => $actor->id, 'resource_id' => $payable, 'data' => [...$common, 'idempotency_key' => (string) Str::uuid(), 'expected_timezone' => 'America/Bogota', 'document_number' => 'NC-SQL', 'document_date' => '2026-12-02', 'confirmed_credit' => true]];
        $payment = ['operation' => 'supplier.payment', 'actor_id' => $actor->id, 'resource_id' => $payable, 'data' => [...$common, 'idempotency_key' => (string) Str::uuid(), 'payment_method_id' => $cash, 'method_revision' => 1, 'cash_session_id' => $session['id'], 'cash_revision' => 1, 'reference' => null, 'confirmed_payment' => true]];
        $accepted = array_column($this->race([$credit, $payment]), 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = [$credit, $payment][array_search(true, $accepted, true)];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('cash_movements', $accepted[1] ? 1 : 0);
        $next = [...$credit, 'data' => [...$credit['data'], 'idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'expected_due' => '4', 'amount' => '4', 'document_number' => 'NC-FINAL-A']];
        $other = [...$next, 'data' => [...$next['data'], 'idempotency_key' => (string) Str::uuid(), 'document_number' => 'NC-FINAL-B']];
        $results = array_column($this->race([$next, $other]), 'accepted');
        sort($results);
        $this->assertSame([false, true], $results);
        $context = $this->getJson('/api/v1/supplier-payables/'.$payable.'/credit-context')->assertOk();
        $context->assertJsonPath('data.balance.due', '0.0000')->assertJsonPath('data.balance.status', 'settled')->assertJsonPath('data.balance.revision', 3);
        $this->assertDatabaseCount('supplier_credits', $accepted[0] ? 2 : 1);
        $this->assertDatabaseCount('supplier_payments', $accepted[1] ? 1 : 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_supplier_payment_concurrency_excludes_overpayment_duplicate_cash_and_closed_sessions(): void
    {
        $this->supplierPaymentRace(false);
    }

    public function test_supplier_restricted_cash_concurrency_preserves_one_session_and_one_payment(): void
    {
        $this->supplierPaymentRace(true);
    }

    private function supplierPaymentRace(bool $restricted): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Pagos SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'supplier-payment-sql@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        [$branch, $item, $supplier, $cash] = app(TenantContext::class)->run($actor->tenant_id, fn () => [Branch::firstOrFail()->id, InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id, Supplier::create(['code' => 'PROV', 'name' => 'Proveedor', 'revision' => 1, 'is_active' => true])->id, PaymentMethod::where('kind', 'cash')->firstOrFail()->id]);
        $order = $this->postJson('/api/v1/purchase-orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'supplier_id' => $supplier, 'supplier_revision' => 1, 'currency' => 'COP', 'reference' => null, 'notes' => null, 'reason' => 'Orden autorizada', 'items' => [['inventory_item_id' => $item, 'quantity' => '1', 'unit_cost' => '10']], 'expected_base_total' => '10'])->assertCreated()->json('data');
        $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/receipts', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reference' => null, 'reason' => 'Recepcion fisica confirmada', 'confirmed_received' => true, 'accept_unassigned_stock' => true, 'items' => [['purchase_order_line_id' => $order['lines'][0]['id'], 'quantity' => '1', 'expected_remaining' => '1', 'stock_revision' => 0, 'expected_stock_quantity' => '0']]])->assertCreated();
        $payable = $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/payable', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'document_number' => 'FACT-PAGO', 'document_date' => '2026-12-01', 'due_on' => '2026-12-31', 'amount' => '10', 'confirmed_document' => true, 'reason' => 'Documento verificado'])->assertCreated()->json('data');
        $register = app(TenantContext::class)->run($actor->tenant_id, fn () => CashRegister::create(['branch_id' => $branch, 'name' => 'Caja SQL', 'code' => 'SQL', 'is_active' => true])->id);
        $opening = ['idempotency_key' => (string) Str::uuid(), 'currency' => 'COP', 'opening_amount' => '10'];
        if ($restricted) {
            $opening += ['completion_payable_id' => $payable['id'], 'completion_payable_revision' => 1, 'completion_expected_due' => '10', 'completion_mode' => 'supplier_pay', 'completion_reason' => 'Documento previo', 'completion_confirmed' => true];
            $job = ['operation' => 'cash.open', 'actor_id' => $actor->id, 'resource_id' => $register, 'data' => $opening];
            $results = $this->race([$job, [...$job, 'data' => [...$opening, 'idempotency_key' => (string) Str::uuid()]]]);
            $accepted = array_column($results, 'accepted');
            sort($accepted);
            $this->assertSame([false, true], $accepted);
            $session = ['id' => $results[$results[0]['accepted'] ? 0 : 1]['id']];
            $this->assertDatabaseCount('cash_sessions', 1);
        } else {
            $session = $this->postJson('/api/v1/cash/registers/'.$register.'/open', $opening)->assertCreated()->json('data');
        }
        $data = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'expected_due' => '10', 'currency' => 'COP', 'amount' => '6', 'payment_method_id' => $cash, 'method_revision' => 1, 'cash_session_id' => $session['id'], 'cash_revision' => 1, 'reference' => null, 'reason' => 'Pago fisico confirmado', 'confirmed_payment' => true];
        $job = ['operation' => 'supplier.payment', 'actor_id' => $actor->id, 'resource_id' => $payable['id'], 'data' => $data];
        $second = [...$job, 'data' => [...$data, 'idempotency_key' => (string) Str::uuid()]];
        $accepted = array_column($this->race([$job, $second]), 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = [$job, $second][array_search(true, $accepted, true)];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('supplier_payments', 1);
        $this->assertDatabaseCount('cash_movements', 1);
        $this->assertDatabaseHas('cash_sessions', ['id' => $session['id'], 'expected_amount' => '4.0000', 'revision' => 2]);
        $last = [...$job, 'data' => [...$data, 'idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'expected_due' => '4', 'amount' => '4', 'cash_revision' => 2]];
        $close = ['operation' => 'cash.close', 'actor_id' => $actor->id, 'resource_id' => $session['id'], 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'counted_amount' => '4', 'closing_note' => null]];
        $accepted = array_column($this->race([$last, $close]), 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $this->assertDatabaseCount('supplier_payments', $accepted[0] ? 2 : 1);
        $this->assertDatabaseCount('cash_movements', $accepted[0] ? 2 : 1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_payable_concurrent_documents_and_retries_create_one_debt_per_order_and_supplier_document(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Deuda SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'payable-sql@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        [$branch, $item, $supplier] = app(TenantContext::class)->run($actor->tenant_id, fn () => [Branch::firstOrFail()->id, InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id, Supplier::create(['code' => 'PROV', 'name' => 'Proveedor', 'revision' => 1, 'is_active' => true])->id]);
        $orders = [];
        for ($i = 0; $i < 2; $i++) {
            $order = $this->postJson('/api/v1/purchase-orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'supplier_id' => $supplier, 'supplier_revision' => 1, 'currency' => 'COP', 'reference' => null, 'notes' => null, 'reason' => 'Orden autorizada', 'items' => [['inventory_item_id' => $item, 'quantity' => '1', 'unit_cost' => '10']], 'expected_base_total' => '10'])->assertCreated()->json('data');
            $row = $this->getJson('/api/v1/purchase-orders/'.$order['id'].'/receipt-context')->assertOk()->json('data.lines.0');
            $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/receipts', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reference' => null, 'reason' => 'Recepcion fisica confirmada', 'confirmed_received' => true, 'accept_unassigned_stock' => true, 'items' => [['purchase_order_line_id' => $row['id'], 'quantity' => '1', 'expected_remaining' => '1', 'stock_revision' => $row['stock_revision'], 'expected_stock_quantity' => $row['stock_quantity']]]])->assertCreated();
            $orders[] = $order;
        }
        $data = ['revision' => 2, 'currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'document_number' => 'FACT-01', 'document_date' => '2026-12-01', 'due_on' => '2026-12-31', 'amount' => '10.25', 'confirmed_document' => true, 'reason' => 'Documento verificado'];
        $job = ['operation' => 'purchase.payable', 'actor_id' => $actor->id, 'resource_id' => $orders[0]['id'], 'data' => [...$data, 'idempotency_key' => (string) Str::uuid()]];
        $other = [...$job, 'data' => [...$data, 'document_number' => 'FACT-02', 'idempotency_key' => (string) Str::uuid()]];
        $results = $this->race([$job, $other]);
        $accepted = array_column($results, 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = [$job, $other][array_search(true, $accepted, true)];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $duplicate = [...$winner, 'resource_id' => $orders[1]['id'], 'data' => [...$winner['data'], 'idempotency_key' => (string) Str::uuid(), 'document_number' => strtolower($winner['data']['document_number'])]];
        $this->assertSame([false, false], array_column($this->race([$duplicate, $duplicate]), 'accepted'));
        $this->assertDatabaseCount('supplier_payables', 1);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_purchase_receipts_and_cancellation_are_mutually_exclusive_and_cannot_overreceive(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Recepcion SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'receive-sql@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        [$branch, $item, $supplier] = app(TenantContext::class)->run($actor->tenant_id, fn () => [Branch::firstOrFail()->id, InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id, Supplier::create(['code' => 'PROV', 'name' => 'Proveedor', 'revision' => 1, 'is_active' => true])->id]);
        $draft = ['branch_id' => $branch, 'supplier_id' => $supplier, 'supplier_revision' => 1, 'currency' => 'COP', 'reference' => null, 'notes' => null, 'reason' => 'Orden autorizada', 'items' => [['inventory_item_id' => $item, 'quantity' => '1', 'unit_cost' => '10']], 'expected_base_total' => '10'];
        $order = $this->postJson('/api/v1/purchase-orders', ['idempotency_key' => (string) Str::uuid(), ...$draft])->assertCreated()->json('data');
        $receiveData = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reference' => null, 'reason' => 'Recepcion fisica confirmada', 'confirmed_received' => true, 'accept_unassigned_stock' => true, 'items' => [['purchase_order_line_id' => $order['lines'][0]['id'], 'quantity' => '1', 'expected_remaining' => '1', 'stock_revision' => 0, 'expected_stock_quantity' => '0']]];
        $jobs = [
            ['operation' => 'purchase.receive', 'actor_id' => $actor->id, 'resource_id' => $order['id'], 'data' => $receiveData],
            ['operation' => 'purchase.cancel', 'actor_id' => $actor->id, 'resource_id' => $order['id'], 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reason' => 'Anulacion autorizada']],
        ];
        $results = $this->race($jobs);
        $accepted = array_column($results, 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = array_search(true, $accepted, true);
        $this->assertSame([true, true], array_column($this->race([$jobs[$winner], $jobs[$winner]]), 'accepted'));
        $this->assertDatabaseCount('purchase_order_events', 1);
        $this->assertDatabaseCount('purchase_receipts', $winner === 0 ? 1 : 0);
        $this->assertDatabaseCount('inventory_movements', $winner === 0 ? 1 : 0);
        $second = $this->postJson('/api/v1/purchase-orders', ['idempotency_key' => (string) Str::uuid(), ...$draft])->assertCreated()->json('data');
        $context = $this->getJson('/api/v1/purchase-orders/'.$second['id'].'/receipt-context')->assertOk()->json('data');
        $row = $context['lines'][0];
        $receiveData['items'] = [['purchase_order_line_id' => $row['id'], 'quantity' => '0.6', 'expected_remaining' => '1', 'stock_revision' => $row['stock_revision'], 'expected_stock_quantity' => $row['stock_quantity']]];
        $jobs = [];
        for ($i = 0; $i < 2; $i++) {
            $jobs[] = ['operation' => 'purchase.receive', 'actor_id' => $actor->id, 'resource_id' => $second['id'], 'data' => [...$receiveData, 'idempotency_key' => (string) Str::uuid()]];
        }
        $accepted = array_column($this->race($jobs), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->getJson('/api/v1/purchase-orders/'.$second['id'].'/receipt-context')->assertOk()->assertJsonPath('data.lines.0.remaining_quantity', '0.4000')->assertJsonPath('data.revision', 2);
        $this->assertDatabaseCount('purchase_order_events', 2);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_purchase_lost_response_concurrent_retries_create_one_order_and_one_set_of_lines(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Compras SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'purchase-sql@example.test', 'password' => 'SeguraNexora123']);
        [$branch, $item, $supplier] = app(TenantContext::class)->run($actor->tenant_id, fn () => [Branch::firstOrFail()->id, InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id, Supplier::create(['code' => 'PROV', 'name' => 'Proveedor', 'revision' => 1, 'is_active' => true])->id]);
        $job = ['operation' => 'purchase.create', 'actor_id' => $actor->id, 'resource_id' => 0, 'data' => ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'supplier_id' => $supplier, 'supplier_revision' => 1, 'currency' => 'COP', 'reference' => null, 'notes' => null, 'reason' => 'Orden autorizada', 'items' => [['inventory_item_id' => $item, 'quantity' => '2.5', 'unit_cost' => '1000.1234']], 'expected_base_total' => '2500.31']];
        $results = $this->race([$job, $job]);
        $this->assertSame([true, true], array_column($results, 'accepted'));
        $this->assertSame($results[0]['id'], $results[1]['id']);
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->assertDatabaseCount('purchase_order_lines', 1);
        $this->assertDatabaseHas('purchase_orders', ['base_total' => '2500.3100']);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('payments', 0);
        $cancelJobs = [];
        for ($i = 0; $i < 2; $i++) {
            $cancelJobs[] = ['operation' => 'purchase.cancel', 'actor_id' => $actor->id, 'resource_id' => $results[0]['id'], 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reason' => 'Anulacion autorizada']];
        }
        $results = $this->race($cancelJobs);
        $accepted = array_column($results, 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = array_search(true, $accepted, true);
        $this->assertSame([true, true], array_column($this->race([$cancelJobs[$winner], $cancelJobs[$winner]]), 'accepted'));
        $this->assertDatabaseCount('purchase_order_events', 1);
        $this->assertDatabaseHas('purchase_order_events', ['kind' => 'cancelled', 'revision' => 2]);
        $this->assertDatabaseHas('purchase_orders', ['revision' => 1, 'base_total' => '2500.3100']);

    }
}
