<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Supplier;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class PurchaseOrderConcurrencyTest extends SqlConcurrencyTestCase
{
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
