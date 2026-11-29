<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\InventoryItem;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class InventoryConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_competing_inventory_exits_cannot_overdraw_stock(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Stock SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'stock-sql@example.test', 'password' => 'SeguraNexora123']);
        [$branch,$item] = app(TenantContext::class)->run($actor->tenant_id, fn () => [Branch::firstOrFail()->id, InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id]);
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        $data = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'revision' => 0, 'expected_quantity' => '0', 'quantity' => '5', 'direction' => 'in', 'reason' => 'Ingreso inicial'];
        $this->postJson('/api/v1/inventory/items/'.$item.'/movements', $data)->assertOk();
        $job = ['operation' => 'inventory.move', 'actor_id' => $actor->id, 'resource_id' => $item, 'data' => [...$data, 'idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'expected_quantity' => '5', 'quantity' => '4', 'direction' => 'out', 'reason' => 'Salida concurrente']];
        $other = $job;
        $other['data']['idempotency_key'] = (string) Str::uuid();
        $accepted = array_column($this->race([$job, $other]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseHas('inventory_balances', ['branch_id' => $branch, 'inventory_item_id' => $item, 'quantity' => '1.0000', 'revision' => 2]);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('sales', 0);
    }
}
