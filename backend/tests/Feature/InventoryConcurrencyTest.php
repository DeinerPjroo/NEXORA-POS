<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\InventoryBalance;
use App\Models\InventoryItem;
use App\Models\InventoryLotReceipt;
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
        $destination = app(TenantContext::class)->run($actor->tenant_id, fn () => Branch::create(['name' => 'Destino', 'code' => 'DEST', 'is_active' => true])->id);
        $job = ['operation' => 'inventory.transfer', 'actor_id' => $actor->id, 'resource_id' => $item, 'data' => ['idempotency_key' => (string) Str::uuid(), 'from_branch_id' => $branch, 'to_branch_id' => $destination, 'from_revision' => 2, 'to_revision' => 0, 'from_quantity' => '1', 'to_quantity' => '0', 'quantity' => '0.5', 'reason' => 'Traslado concurrente', 'confirmed_handover' => true]];
        $other = $job;
        $other['data']['idempotency_key'] = (string) Str::uuid();
        $accepted = array_column($this->race([$job, $other]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseHas('inventory_balances', ['branch_id' => $branch, 'quantity' => '0.5000', 'revision' => 3]);
        $this->assertDatabaseHas('inventory_balances', ['branch_id' => $destination, 'quantity' => '0.5000', 'revision' => 1]);
        $this->assertDatabaseCount('inventory_transfers', 1);
        $this->assertDatabaseCount('inventory_movements', 4);
        $job = ['operation' => 'inventory.count', 'actor_id' => $actor->id, 'resource_id' => $item, 'data' => ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'revision' => 3, 'expected_quantity' => '0.5', 'counted_quantity' => '2', 'confirmed_count' => true, 'reason' => 'Conteo concurrente']];
        $this->assertSame([true, true], array_column($this->race([$job, $job]), 'accepted'));
        $this->assertDatabaseCount('inventory_counts', 1);
        $this->assertDatabaseHas('inventory_balances', ['branch_id' => $branch, 'quantity' => '2.0000', 'revision' => 4]);
        $count = $job;
        $count['data']['idempotency_key'] = (string) Str::uuid();
        $count['data']['revision'] = 4;
        $count['data']['expected_quantity'] = '2';
        $count['data']['counted_quantity'] = '1';
        $move = ['operation' => 'inventory.move', 'actor_id' => $actor->id, 'resource_id' => $item, 'data' => ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'revision' => 4, 'expected_quantity' => '2', 'quantity' => '1', 'direction' => 'out', 'reason' => 'Salida mientras se cuenta']];
        $accepted = array_column($this->race([$count, $move]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseHas('inventory_balances', ['branch_id' => $branch, 'quantity' => '1.0000', 'revision' => 5]);
        $this->assertDatabaseCount('inventory_movements', 6);
        $receipt = ['operation' => 'inventory.lot.receive', 'actor_id' => $actor->id, 'resource_id' => $item, 'data' => ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'revision' => 5, 'expected_quantity' => '1', 'quantity' => '0.25', 'lot_code' => 'SQL-LOT', 'expires_on' => null, 'expected_timezone' => 'America/Bogota', 'confirmed_received' => true, 'reason' => 'Recepcion concurrente']];
        $move['data']['idempotency_key'] = (string) Str::uuid();
        $move['data']['revision'] = 5;
        $move['data']['expected_quantity'] = '1';
        $move['data']['quantity'] = '0.25';
        $accepted = array_column($this->race([$receipt, $move]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('inventory_movements', 7);
        $this->assertDatabaseHas('inventory_balances', ['branch_id' => $branch, 'revision' => 6]);
        $this->assertSame(InventoryLotReceipt::withoutGlobalScopes()->count() === 1 ? '1.2500' : '0.7500', (string) InventoryBalance::withoutGlobalScopes()->where('branch_id', $branch)->value('quantity'));
    }
}
