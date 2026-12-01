<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\InventoryConsumptionEntry;
use App\Models\InventoryItem;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class PreparationConsumptionConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_dispatch_precheck_does_not_reserve_or_allow_competing_preparations_to_overdraw(): void
    {
        $this->runCompetition(false, false, false, true);
    }

    public function test_competing_resolution_and_recovery_share_a_single_consumed_remainder(): void
    {
        $this->runCompetition(false, false, true);
    }

    public function test_competing_non_kitchen_deliveries_cannot_overdraw_and_replays_are_unique(): void
    {
        $this->runCompetition(false, true);
    }

    public function test_competing_fefo_preparations_cannot_overdraw_verified_lot(): void
    {
        $this->runCompetition(true);
    }

    public function test_competing_preparations_cannot_overdraw_and_lost_response_retries_do_not_consume_again(): void
    {
        $this->runCompetition(false);
    }

    private function runCompetition(bool $fefo, bool $withoutKitchen = false, bool $resolve = false, bool $precheck = false): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Preparacion SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'prep-sql@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        [$branch,$item] = app(TenantContext::class)->run($actor->tenant_id, fn () => [Branch::firstOrFail()->id, InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id]);
        $category = $this->postJson('/api/v1/categories', ['name' => 'Carta', 'color' => '#7258df', 'is_active' => true])->assertCreated()->json('id');
        $product = $this->postJson('/api/v1/products', ['name' => 'Pizza', 'sku' => 'PIZZA', 'sale_price' => '18000', 'currency' => 'COP', 'category_id' => $category, 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $station = $this->postJson('/api/v1/kitchen-stations', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'name' => 'Pizzas', 'color' => '#7258df', 'target_minutes' => 10, 'is_active' => true])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/kitchen-routes', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'product_id' => $product, 'product_revision' => 1, 'kitchen_station_id' => $station, 'is_active' => true])->assertOk();
        $this->postJson('/api/v1/recipes', ['idempotency_key' => (string) Str::uuid(), 'revision' => 0, 'kind' => 'product', 'product_id' => $product, 'product_revision' => 2, 'name' => 'Pizza base', 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => 1, 'waste_percent' => '0', 'is_active' => true, 'reason' => 'Receta validada', 'ingredients' => [['inventory_item_id' => $item, 'quantity' => '250', 'unit' => 'g']]])->assertCreated();
        $this->postJson('/api/v1/inventory/items/'.$item.'/movements', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'revision' => 0, 'expected_quantity' => '0', 'quantity' => '0.75', 'direction' => 'in', 'reason' => 'Ingreso fisico confirmado'])->assertOk();
        if ($fefo) {
            // La entrada anterior se registra como sin lote; crear recepcion real adicional y asignarla.
            $receipt = $this->postJson('/api/v1/inventory/items/'.$item.'/lot-receipts', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'revision' => 1, 'expected_quantity' => '0.75', 'quantity' => '0.75', 'lot_code' => 'CARRERA', 'expires_on' => '2099-12-31', 'expected_timezone' => $actor->tenant()->firstOrFail()->timezone, 'confirmed_received' => true, 'reason' => 'Recepcion fisica confirmada'])->assertOk()->json('data');
            $this->postJson('/api/v1/inventory/lot-receipts/'.$receipt['id'].'/allocations', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'expected_quantity' => '1.5', 'lot_revision' => 0, 'expected_lot_quantity' => '0', 'quantity' => '0.75', 'confirmed_quantity' => true, 'reason' => 'Asignacion fisica confirmada'])->assertOk();
        }
        $this->putJson('/api/v1/inventory-consumption/policy', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'revision' => 0, 'is_enabled' => true, 'allow_unassigned' => ! $fefo, 'allow_fefo' => $fefo, 'consume_without_kitchen' => $withoutKitchen, 'dispatch_stock_check' => $precheck ? 'block' : 'off', 'reason' => 'Stock sin lote autorizado'])->assertOk();
        $jobs = [];
        for ($i = 0; $i < 2; $i++) {
            $order = $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $product, 'product_revision' => 2, 'quantity' => 2, 'expected_unit_price' => '18000']]])->assertCreated()->json('data');
            if ($withoutKitchen) {
                foreach (['preparing', 'ready'] as $state) {
                    $order = $this->postJson('/api/v1/orders/'.$order['id'].'/status', ['idempotency_key' => (string) Str::uuid(), 'revision' => $order['revision'], 'status' => $state])->assertOk()->json('data');
                }
                $jobs[] = ['operation' => 'order.state', 'actor_id' => $actor->id, 'resource_id' => $order['id'], 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => $order['revision'], 'status' => 'delivered']];

                continue;
            }
            $ticket = $this->postJson('/api/v1/orders/'.$order['id'].'/kitchen-dispatch', ['idempotency_key' => (string) Str::uuid(), 'order_revision' => $order['revision'], ...($precheck ? ['stock_policy_revision' => 1] : [])])->assertCreated()->json('data.tickets.0');
            $jobs[] = ['operation' => 'kitchen.start', 'actor_id' => $actor->id, 'resource_id' => $ticket['id'], 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'status' => 'preparing']];
        }
        $results = $this->race($jobs);
        $accepted = array_column($results, 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = array_search(true, $accepted, true);
        $this->assertSame([true, true], array_column($this->race([$jobs[$winner], $jobs[$winner]]), 'accepted'));
        $this->assertDatabaseCount('inventory_consumptions', 1);
        $this->assertDatabaseCount('inventory_consumption_entries', 1);
        $this->assertDatabaseCount('inventory_movements', $fefo ? 3 : 2);
        if ($fefo) {
            $this->assertDatabaseHas('inventory_lot_balances', ['quantity' => '0.2500']);
            $this->assertDatabaseCount('inventory_lot_events', 2);
        }
        $this->assertDatabaseHas('inventory_balances', ['quantity' => $fefo ? '1.0000' : '0.2500']);
        $this->assertDatabaseCount('sales', 0);
        if ($resolve) {
            $entry = app(TenantContext::class)->run($actor->tenant_id, fn () => InventoryConsumptionEntry::firstOrFail());
            $jobs = [];
            foreach (['recover', 'waste'] as $kind) {
                $jobs[] = ['operation' => 'inventory.resolve', 'actor_id' => $actor->id, 'resource_id' => $entry->id, 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 0, 'expected_remaining' => '0.5', 'quantity' => '0.3', 'kind' => $kind, 'reason' => 'Destino fisico confirmado', 'confirmed_quantity' => true]];
            }
            $results = $this->race($jobs);
            $accepted = array_column($results, 'accepted');
            $sorted = $accepted;
            sort($sorted);
            $this->assertSame([false, true], $sorted);
            $winner = array_search(true, $accepted, true);
            $this->assertSame([true, true], array_column($this->race([$jobs[$winner], $jobs[$winner]]), 'accepted'));
            $this->assertDatabaseCount('inventory_consumption_resolutions', 1);
            $this->assertDatabaseHas('inventory_consumption_resolutions', ['after_remaining' => '0.2000', 'revision' => 1]);
            $this->assertDatabaseHas('inventory_balances', ['quantity' => $jobs[$winner]['data']['kind'] === 'recover' ? '0.5500' : '0.2500']);
            $this->assertDatabaseCount('inventory_movements', $jobs[$winner]['data']['kind'] === 'recover' ? 3 : 2);
        }

    }
}
