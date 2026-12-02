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
