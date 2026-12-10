<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Inventory\RecipeFraction;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\InventoryBalance;
use App\Models\InventoryConsumption;
use App\Models\InventoryItem;
use App\Models\KitchenDispatch;
use App\Models\OrderDelivery;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PreparationConsumptionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    private int $item;

    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = $this->company('prep@example.test');
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        [$this->branch,$this->item] = app(TenantContext::class)->run($this->owner->tenant_id, fn () => [Branch::firstOrFail()->id, InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id]);
        $category = $this->postJson('/api/v1/categories', ['name' => 'Carta', 'color' => '#7258df', 'is_active' => true])->assertCreated()->json('id');
        $this->product = $this->postJson('/api/v1/products', ['name' => 'Pizza', 'sku' => 'PIZZA', 'sale_price' => '18000', 'currency' => 'COP', 'category_id' => $category, 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $station = $this->postJson('/api/v1/kitchen-stations', [...$this->key(), 'branch_id' => $this->branch, 'name' => 'Pizzas', 'color' => '#7258df', 'target_minutes' => 10, 'is_active' => true])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/kitchen-routes', [...$this->key(), 'branch_id' => $this->branch, 'product_id' => $this->product, 'product_revision' => 1, 'kitchen_station_id' => $station, 'is_active' => true])->assertOk();
        $this->postJson('/api/v1/recipe-costs/items/'.$this->item, [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'unit_cost' => '3000', 'currency' => 'COP', 'expected_timezone' => $this->owner->tenant()->firstOrFail()->timezone, 'effective_on' => '2000-01-01', 'source' => 'Compra documentada', 'reason' => 'Costo autorizado'])->assertCreated();
    }

    private function company(string $email): User
    {
        return app(RegisterCompany::class)->execute(['company_name' => 'Preparaciones', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => $email, 'password' => 'SeguraNexora123']);
    }

    private function key(): array
    {
        return ['idempotency_key' => (string) Str::uuid()];
    }

    private function recipe(string $quantity = '250', int $portions = 1): array
    {
        return $this->postJson('/api/v1/recipes', [...$this->key(), 'revision' => 0, 'kind' => 'product', 'product_id' => $this->product, 'product_revision' => 2, 'name' => 'Pizza base', 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => $portions, 'waste_percent' => '10', 'is_active' => true, 'reason' => 'Receta verificada', 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => $quantity, 'unit' => 'g']]])->assertCreated()->json('data');
    }

    private function stock(string $quantity = '2'): void
    {
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/movements', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'expected_quantity' => '0', 'quantity' => $quantity, 'direction' => 'in', 'reason' => 'Recepcion fisica confirmada'])->assertOk();
    }

    private function enable(array $extra = [])
    {
        return $this->putJson('/api/v1/inventory-consumption/policy', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'is_enabled' => true, 'allow_unassigned' => true, 'reason' => 'Stock apto sin lote autorizado', ...$extra]);
    }

    private function work(int $quantity = 2, bool $delivery = false, bool $dispatch = true): array
    {
        $order = $this->postJson('/api/v1/orders', [...$this->key(), 'branch_id' => $this->branch, 'channel' => $delivery ? 'delivery' : 'takeaway', 'currency' => 'COP', ...($delivery ? ['delivery' => ['recipient_name' => 'Cliente', 'phone' => '3001234567', 'address' => 'Calle principal 123']] : []), 'items' => [['product_id' => $this->product, 'product_revision' => 2, 'quantity' => $quantity, 'expected_unit_price' => '18000']]])->assertCreated()->json('data');
        if (! $dispatch) {
            return [$order, null];
        }
        $ticket = $this->postJson('/api/v1/orders/'.$order['id'].'/kitchen-dispatch', [...$this->key(), 'order_revision' => $order['revision']])->assertCreated()->json('data.tickets.0');

        return [$order, $ticket];
    }

    private function start(array $ticket, ?array $body = null)
    {
        return $this->postJson('/api/v1/kitchen-tickets/'.$ticket['id'].'/status', $body ?? [...$this->key(), 'revision' => $ticket['revision'], 'status' => 'preparing']);
    }

    public function test_start_is_atomic_idempotent_and_later_states_do_not_consume_again(): void
    {
        $this->recipe();
        $this->stock();
        $this->enable()->assertOk();
        [$order,$ticket] = $this->work();
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $body = [...$this->key(), 'revision' => 1, 'status' => 'preparing'];
        $started = $this->start($ticket, $body)->assertOk()->assertJsonPath('data.lines.0.inventory_consumption.inherited', false)->json('data');
        $this->start($ticket, $body)->assertOk();
        $this->start($ticket)->assertConflict();
        $this->assertDatabaseHas('inventory_balances', ['inventory_item_id' => $this->item, 'quantity' => '1.5000']);
        $this->assertDatabaseCount('inventory_consumptions', 1);
        $this->assertDatabaseCount('inventory_consumption_entries', 1);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->getJson('/api/v1/inventory-consumption?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.cost_snapshot.total_cost', '1500.0000')->assertJsonPath('data.0.entries.0.quantity', '0.5000');
        $ready = $this->postJson('/api/v1/kitchen-tickets/'.$ticket['id'].'/status', [...$this->key(), 'revision' => $started['revision'], 'status' => 'ready'])->assertOk()->json('data');
        $this->postJson('/api/v1/kitchen-tickets/'.$ticket['id'].'/status', [...$this->key(), 'revision' => $ready['revision'], 'status' => 'delivered'])->assertOk();
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_disabled_is_compatible_but_enabled_requires_recipe_stock_and_audit(): void
    {
        [$order,$ticket] = $this->work();
        $this->start($ticket)->assertOk();
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->enable(['allow_unassigned' => false])->assertUnprocessable();
        $this->enable()->assertOk();
        [$order,$ticket] = $this->work();
        $this->start($ticket)->assertUnprocessable();
        $this->recipe();
        $this->start($ticket)->assertUnprocessable();
        $this->stock();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.consumption.recorded') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = [...$this->key(), 'revision' => 1, 'status' => 'preparing'];
        $this->start($ticket, $body)->assertServerError();
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('kitchen_tickets', ['id' => $ticket['id'], 'status' => 'new', 'revision' => 1]);
        $fail = false;
        $this->start($ticket, $body)->assertOk();
        $this->assertDatabaseCount('inventory_consumptions', 1);
    }

    public function test_fractional_recipe_consolidates_exactly_and_rounds_up_only_at_stock_precision(): void
    {
        $this->recipe('1000', 3);
        $this->stock();
        $this->enable()->assertOk();
        [, $ticket] = $this->work(1);
        $this->start($ticket)->assertOk();
        $this->assertDatabaseHas('inventory_consumption_entries', ['quantity' => '0.3334']);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.6666']);
        $root = app(TenantContext::class)->run($this->owner->tenant_id, fn () => InventoryConsumption::firstOrFail());
        $this->assertSame(['1', '3'], $root->recipe_snapshot['requirements']['ingredients'][0]['fraction']);
        $this->assertSame('1000.2000', $root->cost_snapshot['total_cost']);
    }

    public function test_corrections_keep_consumed_quantity_without_return_or_second_consumption(): void
    {
        $this->recipe();
        $this->stock();
        $this->enable()->assertOk();
        [$order,$ticket] = $this->work(2, true);
        $this->start($ticket)->assertOk();
        $fresh = $this->getJson('/api/v1/orders/'.$order['id'])->assertOk()->json('data');
        $this->postJson('/api/v1/orders/'.$order['id'].'/item-changes', [...$this->key(), 'order_revision' => $fresh['revision'], 'delivery_revision' => $fresh['delivery_revision'], 'item_id' => $order['items'][0]['id'], 'action' => 'correct', 'quantity' => 1, 'notes' => 'Sin oregano', 'reason' => 'Correccion del cliente'])->assertOk();
        $this->assertDatabaseCount('inventory_consumption_aliases', 1);
        $this->assertDatabaseCount('inventory_consumptions', 1);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.5000']);
        $this->getJson('/api/v1/orders/'.$order['id'].'/kitchen-tickets')->assertOk()->assertJsonPath('data.0.lines.1.inventory_consumption.inherited', true);
        $this->getJson('/api/v1/inventory-consumption?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.ordered_quantity', 2)->assertJsonCount(1, 'data.0.corrections');
    }

    public function test_cook_can_start_but_cannot_adjust_stock_configure_policy_or_read_costs(): void
    {
        $this->recipe();
        $this->stock();
        $this->enable()->assertOk();
        [$order,$ticket] = $this->work();
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Cocina', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['kitchen.view', 'kitchen.operate'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $result = $this->start($ticket)->assertOk();
        $result->assertJsonMissingPath('data.lines.0.inventory_consumption.cost_snapshot');
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/movements', [...$this->key()])->assertForbidden();
        $this->enable()->assertForbidden();
        $this->getJson('/api/v1/inventory-consumption?branch_id='.$this->branch)->assertForbidden();
        $reader = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Consulta consumos', 'is_owner' => false]));
        $reader->permissions()->attach(Permission::whereIn('key', ['recipes.view', 'inventory.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $reader->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson('/api/v1/inventory-consumption?branch_id='.$this->branch)->assertOk()->assertJsonMissingPath('data.0.cost_snapshot');
        $other = $this->company('other-prep@example.test');
        $this->actingAs($other);
        $this->start($ticket)->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->start($ticket)->assertNotFound();
    }

    public function test_assigned_lots_cannot_be_consumed_as_unassigned_and_ticket_is_preserved(): void
    {
        $this->recipe();
        $this->enable()->assertOk();
        $receipt = $this->postJson('/api/v1/inventory/items/'.$this->item.'/lot-receipts', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'expected_quantity' => '0', 'quantity' => '2', 'lot_code' => 'SOLO-LOTE', 'expires_on' => '2099-12-31', 'expected_timezone' => $this->owner->tenant()->firstOrFail()->timezone, 'confirmed_received' => true, 'reason' => 'Recepcion fisica confirmada'])->assertOk()->json('data');
        $this->postJson('/api/v1/inventory/lot-receipts/'.$receipt['id'].'/allocations', [...$this->key(), 'revision' => 1, 'expected_quantity' => '2', 'lot_revision' => 0, 'expected_lot_quantity' => '0', 'quantity' => '2', 'confirmed_quantity' => true, 'reason' => 'Asignacion fisica confirmada'])->assertOk();
        [, $ticket] = $this->work();
        $this->start($ticket)->assertUnprocessable();
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '2.0000']);
        $this->assertDatabaseHas('inventory_lot_balances', ['quantity' => '2.0000']);
        $this->assertDatabaseHas('kitchen_tickets', ['id' => $ticket['id'], 'status' => 'new', 'revision' => 1]);
    }

    private function assignedLot(string $code, string $quantity, ?string $date): int
    {
        // Consultar los saldos persistidos solo como fixture, sin fabricar existencia.
        $current = app(TenantContext::class)->run($this->owner->tenant_id, fn () => InventoryBalance::where('inventory_item_id', $this->item)->first());
        $receipt = $this->postJson('/api/v1/inventory/items/'.$this->item.'/lot-receipts', [...$this->key(), 'branch_id' => $this->branch, 'revision' => $current?->revision ?? 0, 'expected_quantity' => $current?->quantity ?? '0', 'quantity' => $quantity, 'lot_code' => $code, 'expires_on' => $date, 'expected_timezone' => $this->owner->tenant()->firstOrFail()->timezone, 'confirmed_received' => true, 'reason' => 'Recepcion fisica confirmada'])->assertOk()->json('data');
        $current = app(TenantContext::class)->run($this->owner->tenant_id, fn () => InventoryBalance::where('inventory_item_id', $this->item)->firstOrFail());
        $this->postJson('/api/v1/inventory/lot-receipts/'.$receipt['id'].'/allocations', [...$this->key(), 'revision' => $current->revision, 'expected_quantity' => $current->quantity, 'lot_revision' => 0, 'expected_lot_quantity' => '0', 'quantity' => $quantity, 'confirmed_quantity' => true, 'reason' => 'Asignacion fisica confirmada'])->assertOk();

        return $receipt['id'];
    }

    public function test_fefo_orders_verified_lots_skips_expired_and_replays_once(): void
    {
        $this->recipe();
        $later = $this->assignedLot('TARDE', '0.3', '2099-12-31');
        $expired = $this->assignedLot('VENCIDO', '1', '2000-01-01');
        $earlier = $this->assignedLot('PRIMERO', '0.3', '2099-01-01');
        $undated = $this->assignedLot('SIN-FECHA', '1', null);
        $this->enable(['allow_unassigned' => false, 'allow_fefo' => true])->assertOk();
        [, $ticket] = $this->work();
        $body = [...$this->key(), 'revision' => 1, 'status' => 'preparing'];
        $this->start($ticket, $body)->assertOk();
        $this->start($ticket, $body)->assertOk();
        $this->assertDatabaseHas('inventory_lot_balances', ['inventory_lot_receipt_id' => $earlier, 'quantity' => '0.0000']);
        $this->assertDatabaseHas('inventory_lot_balances', ['inventory_lot_receipt_id' => $later, 'quantity' => '0.1000']);
        $this->assertDatabaseHas('inventory_lot_balances', ['inventory_lot_receipt_id' => $expired, 'quantity' => '1.0000']);
        $this->assertDatabaseHas('inventory_lot_balances', ['inventory_lot_receipt_id' => $undated, 'quantity' => '1.0000']);
        $this->assertDatabaseCount('inventory_consumption_entries', 2);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '2.1000']);
        $events = DB::table('inventory_lot_events')->where('kind', 'withdraw')->orderBy('id')->pluck('inventory_lot_receipt_id')->all();
        $this->assertSame([$earlier, $later], $events);
    }

    public function test_fefo_insufficient_rolls_back_partial_lot_and_can_use_only_authorized_remainder(): void
    {
        $this->recipe();
        $lot = $this->assignedLot('POCO', '0.3', '2099-01-01');
        $this->enable(['allow_unassigned' => false, 'allow_fefo' => true])->assertOk();
        [, $ticket] = $this->work();
        $this->start($ticket)->assertUnprocessable();
        $this->assertDatabaseHas('inventory_lot_balances', ['inventory_lot_receipt_id' => $lot, 'quantity' => '0.3000', 'revision' => 1]);
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $this->assertDatabaseCount('inventory_consumption_entries', 0);
        $this->assertDatabaseHas('kitchen_tickets', ['id' => $ticket['id'], 'status' => 'new']);
        $current = app(TenantContext::class)->run($this->owner->tenant_id, fn () => InventoryBalance::firstOrFail());
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/movements', [...$this->key(), 'branch_id' => $this->branch, 'revision' => $current->revision, 'expected_quantity' => $current->quantity, 'quantity' => '0.2', 'direction' => 'in', 'reason' => 'Recepcion fisica confirmada'])->assertOk();
        $this->enable(['revision' => 1, 'allow_fefo' => true])->assertOk();
        $this->start($ticket)->assertOk();
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '0.0000']);
        $this->assertDatabaseHas('inventory_consumption_entries', ['quantity' => '0.3000', 'stock_pool' => 'fefo']);
        $this->assertDatabaseHas('inventory_consumption_entries', ['quantity' => '0.2000', 'stock_pool' => 'unassigned']);
    }

    private function readyWithoutKitchen(bool $delivery = false): array
    {
        [$order] = $this->work(2, $delivery, false);
        foreach (['preparing', 'ready'] as $state) {
            $order = $this->postJson('/api/v1/orders/'.$order['id'].'/status', [...$this->key(), 'revision' => $order['revision'], 'status' => $state])->assertOk()->json('data');
        }

        return $order;
    }

    public function test_without_kitchen_consumes_only_at_delivery_and_replay_keeps_one_record(): void
    {
        $this->recipe();
        $this->stock();
        $this->enable(['consume_without_kitchen' => true])->assertOk();
        $order = $this->readyWithoutKitchen();
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '2.0000']);
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Entrega limitada', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['orders.view', 'orders.manage'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $body = [...$this->key(), 'revision' => $order['revision'], 'status' => 'delivered'];
        $url = '/api/v1/orders/'.$order['id'].'/status';
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, [...$body, ...$this->key()])->assertConflict();
        $this->assertDatabaseCount('inventory_consumptions', 1);
        $this->assertDatabaseHas('inventory_consumptions', ['event' => 'order_delivered', 'kitchen_ticket_id' => null, 'kitchen_ticket_line_id' => null]);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.5000']);
        $this->assertDatabaseCount('kitchen_tickets', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/movements', [...$this->key()])->assertForbidden();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->postJson($url, $body)->assertNotFound();
    }

    public function test_without_kitchen_opt_in_and_shortage_rollback_preserve_order(): void
    {
        $this->recipe();
        $this->enable()->assertOk();
        $legacy = $this->readyWithoutKitchen();
        $this->postJson('/api/v1/orders/'.$legacy['id'].'/status', [...$this->key(), 'revision' => $legacy['revision'], 'status' => 'delivered'])->assertOk();
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $this->enable(['revision' => 1, 'consume_without_kitchen' => true])->assertOk();
        $order = $this->readyWithoutKitchen();
        $url = '/api/v1/orders/'.$order['id'].'/status';
        $body = [...$this->key(), 'revision' => $order['revision'], 'status' => 'delivered'];
        $this->postJson($url, $body)->assertUnprocessable();
        $this->assertDatabaseHas('orders', ['id' => $order['id'], 'status' => 'ready', 'revision' => $order['revision']]);
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->stock();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'order.status.changed') {
                throw new \RuntimeException('audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertStatus(500);
        $fail = false;
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '2.0000']);
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $this->postJson($url, $body)->assertOk();
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.5000']);
        $this->assertDatabaseCount('inventory_consumptions', 1);
    }

    public function test_delivery_without_kitchen_consumes_at_handoff_not_customer_arrival(): void
    {
        $this->recipe();
        $this->stock();
        $this->enable(['consume_without_kitchen' => true])->assertOk();
        $order = $this->readyWithoutKitchen(true);
        $delivery = app(TenantContext::class)->run($this->owner->tenant_id, fn () => OrderDelivery::where('order_id', $order['id'])->firstOrFail());
        $url = '/api/v1/deliveries/'.$delivery->id.'/status';
        $this->postJson($url, [...$this->key(), 'revision' => 1, 'status' => 'assigned', 'courier_id' => $this->owner->id])->assertOk();
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Reparto limitado', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['orders.view', 'deliveries.operate'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $body = [...$this->key(), 'revision' => 2, 'status' => 'out_for_delivery'];
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, $body)->assertOk();
        $this->assertDatabaseCount('inventory_consumptions', 1);
        $this->assertDatabaseHas('inventory_consumptions', ['event' => 'delivery_handoff', 'kitchen_ticket_id' => null]);
        $this->postJson($url, [...$this->key(), 'revision' => 3, 'status' => 'delivered'])->assertOk();
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.5000']);
        $this->assertDatabaseCount('inventory_consumptions', 1);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_delivery_handoff_does_not_repeat_kitchen_consumption_when_both_are_enabled(): void
    {
        $this->recipe();
        $this->stock();
        $this->enable(['consume_without_kitchen' => true])->assertOk();
        [$order, $ticket] = $this->work(2, true);
        $ticket = $this->start($ticket)->assertOk()->json('data');
        $this->postJson('/api/v1/kitchen-tickets/'.$ticket['id'].'/status', [...$this->key(), 'revision' => $ticket['revision'], 'status' => 'ready'])->assertOk();
        $delivery = app(TenantContext::class)->run($this->owner->tenant_id, fn () => OrderDelivery::where('order_id', $order['id'])->firstOrFail());
        $url = '/api/v1/deliveries/'.$delivery->id.'/status';
        $this->postJson($url, [...$this->key(), 'revision' => 1, 'status' => 'assigned', 'courier_id' => $this->owner->id])->assertOk();
        $this->postJson($url, [...$this->key(), 'revision' => 2, 'status' => 'out_for_delivery'])->assertOk();
        $this->assertDatabaseCount('inventory_consumptions', 1);
        $this->assertDatabaseCount('inventory_consumption_entries', 1);
        $this->assertDatabaseHas('inventory_consumptions', ['event' => 'kitchen_start']);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.5000']);
    }

    private function consumedEntry(bool $lot = false, ?string $expires = null): array
    {
        $this->recipe();
        if ($lot) {
            $this->assignedLot('RECUPERABLE', '2', $expires ?? '2099-01-01');
        } else {
            $this->stock();
        }
        $this->enable(['allow_fefo' => $lot, 'allow_unassigned' => ! $lot])->assertOk();
        [, $ticket] = $this->work();
        $this->start($ticket)->assertOk();

        return $this->getJson('/api/v1/inventory-consumption?branch_id='.$this->branch)->assertOk()->json('data.0.entries.0');
    }

    public function test_movement_report_counts_consumption_recovery_and_waste_once(): void
    {
        $entry = $this->consumedEntry();
        $url = '/api/v1/inventory-consumption/entries/'.$entry['id'].'/resolutions';
        $body = ['revision' => 0, 'expected_remaining' => '0.5', 'quantity' => '0.2', 'kind' => 'waste', 'confirmed_quantity' => true, 'reason' => 'Perdida fisica confirmada'];
        $this->postJson($url, [...$this->key(), ...$body])->assertOk();
        $this->postJson($url, [...$this->key(), ...$body, 'revision' => 1, 'expected_remaining' => '0.3', 'quantity' => '0.1', 'kind' => 'recover'])->assertOk();
        $zone = $this->owner->tenant()->firstOrFail()->timezone;
        $day = now($zone)->format('Y-m-d');
        $report = '/api/v1/inventory/movements/report?branch_id='.$this->branch.'&from='.$day.'&to='.$day.'&expected_timezone='.urlencode($zone);
        $this->getJson($report)->assertOk()->assertJsonPath('meta.total', 4)->assertJsonPath('summary_rows.0.2', '2.1000')->assertJsonPath('summary_rows.0.3', '0.5000')->assertJsonPath('summary_rows.0.4', '1.6000')->assertJsonPath('summary_rows.0.5', '0.2000');
        $this->getJson($report.'&kind=consumption')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.5', 'Salida');
        $this->getJson($report.'&kind=waste')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.7', 'No aplica');
        $this->getJson($report.'&kind=recovery')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.6', '0.1000');
        $this->assertDatabaseCount('inventory_movements', 3);
    }

    public function test_resolution_waste_does_not_discount_again_and_recovery_is_bounded_and_idempotent(): void
    {
        $entry = $this->consumedEntry();
        $url = '/api/v1/inventory-consumption/entries/'.$entry['id'].'/resolutions';
        $base = ['revision' => 0, 'expected_remaining' => '0.5', 'quantity' => '0.2', 'kind' => 'waste', 'confirmed_quantity' => true, 'reason' => 'Perdida fisica confirmada'];
        $waste = [...$this->key(), ...$base];
        $this->postJson($url, $waste)->assertOk()->assertJsonPath('data.inventory_movement_id', null);
        $this->postJson($url, $waste)->assertOk();
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.5000']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $recover = [...$this->key(), ...$base, 'revision' => 1, 'expected_remaining' => '0.3', 'quantity' => '0.1', 'kind' => 'recover'];
        $this->postJson($url, $recover)->assertOk();
        $this->postJson($url, $recover)->assertOk();
        $this->postJson($url, [...$recover, 'quantity' => '0.2'])->assertConflict();
        $this->postJson($url, [...$this->key(), ...$base])->assertConflict();
        $this->postJson($url, [...$this->key(), ...$base, 'revision' => 2, 'expected_remaining' => '0.2', 'quantity' => '0.3'])->assertUnprocessable();
        $this->postJson($url, [...$this->key(), ...$base, 'revision' => 2, 'expected_remaining' => '0.2', 'quantity' => '0.2', 'kind' => 'recover'])->assertOk();
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.8000']);
        $this->assertDatabaseCount('inventory_consumption_resolutions', 3);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->getJson('/api/v1/inventory-consumption?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.entries.0.remaining_quantity', '0.0000')->assertJsonPath('data.0.entries.0.waste_quantity', '0.2000')->assertJsonPath('data.0.entries.0.recovered_quantity', '0.3000')->assertJsonPath('data.0.entries.0.revision', 3)->assertJsonPath('data.0.cost_snapshot.total_cost', '1500.0000');
    }

    public function test_resolution_recovers_to_original_lot_and_rejects_expired_recovery(): void
    {
        $entry = $this->consumedEntry(true, now()->addDay()->toDateString());
        $url = '/api/v1/inventory-consumption/entries/'.$entry['id'].'/resolutions';
        $base = ['revision' => 0, 'expected_remaining' => '0.5', 'quantity' => '0.2', 'kind' => 'recover', 'confirmed_quantity' => true, 'reason' => 'Ingrediente devuelto fisicamente'];
        $this->postJson($url, [...$this->key(), ...$base])->assertOk();
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.7000']);
        $this->assertDatabaseHas('inventory_lot_balances', ['inventory_lot_receipt_id' => $entry['lot_receipt_id'], 'quantity' => '1.7000', 'revision' => 3]);
        $this->assertDatabaseHas('inventory_lot_events', ['inventory_lot_receipt_id' => $entry['lot_receipt_id'], 'kind' => 'recover', 'difference' => '0.2000']);
        $this->travelTo(now()->addDays(2));
        $next = [...$this->key(), ...$base, 'revision' => 1, 'expected_remaining' => '0.3'];
        $this->postJson($url, $next)->assertUnprocessable();
        $this->postJson($url, [...$next, 'kind' => 'waste'])->assertOk();
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.7000']);
        $this->assertDatabaseCount('inventory_consumption_resolutions', 2);
        $this->travelBack();
    }

    public function test_resolution_recovery_cannot_exceed_original_lot_after_physical_count(): void
    {
        $entry = $this->consumedEntry(true);
        $this->postJson('/api/v1/inventory/lot-receipts/'.$entry['lot_receipt_id'].'/counts', [...$this->key(), 'revision' => 3, 'expected_quantity' => '1.5', 'lot_revision' => 2, 'expected_lot_quantity' => '1.5', 'quantity' => '2', 'confirmed_quantity' => true, 'reason' => 'Conteo fisico verificado'])->assertOk();
        $url = '/api/v1/inventory-consumption/entries/'.$entry['id'].'/resolutions';
        $this->postJson($url, [...$this->key(), 'revision' => 0, 'expected_remaining' => '0.5', 'quantity' => '0.1', 'kind' => 'recover', 'confirmed_quantity' => true, 'reason' => 'Intento de devolucion fisica'])->assertUnprocessable();
        $this->assertDatabaseCount('inventory_consumption_resolutions', 0);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '2.0000']);
        $this->assertDatabaseHas('inventory_lot_balances', ['quantity' => '2.0000']);
    }

    public function test_resolution_permissions_scopes_confirmation_and_audit_rollback(): void
    {
        $entry = $this->consumedEntry();
        $url = '/api/v1/inventory-consumption/entries/'.$entry['id'].'/resolutions';
        $body = [...$this->key(), 'revision' => 0, 'expected_remaining' => '0.5', 'quantity' => '0.2', 'kind' => 'recover', 'confirmed_quantity' => false, 'reason' => 'Devolucion fisica confirmada'];
        $this->postJson($url, $body)->assertUnprocessable();
        $body['confirmed_quantity'] = true;
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.consumption.resolved') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('inventory_consumption_resolutions', 0);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.5000']);
        $fail = false;
        $this->postJson($url, $body)->assertOk();
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Lectura fisica', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['recipes.view', 'inventory.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $originalRole = $this->owner->role_id;
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->postJson($url, $body)->assertForbidden();
        $this->getJson('/api/v1/inventory-consumption?branch_id='.$this->branch)->assertOk()->assertJsonMissingPath('data.0.cost_snapshot')->assertJsonCount(1, 'data.0.entries.0.resolutions');
        $other = $this->company('resolution-other@example.test');
        $this->actingAs($other);
        $this->postJson($url, $body)->assertNotFound();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->postJson($url, $body)->assertNotFound();
    }

    public function test_availability_uses_authorized_lots_and_does_not_mutate_or_reserve(): void
    {
        $this->recipe();
        $this->assignedLot('EXPIRED', '2', '2000-01-01');
        $this->assignedLot('VALID', '0.3', '2099-01-01');
        $this->enable(['allow_fefo' => true, 'allow_unassigned' => false])->assertOk();
        [$order] = $this->work(2, false, false);
        $url = '/api/v1/inventory-consumption/orders/'.$order['id'].'/availability?revision='.$order['revision'];
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'shortage')->assertJsonPath('data.ingredients.0.required_quantity', '0.5000')->assertJsonPath('data.ingredients.0.available_quantity', '0.3000')->assertJsonPath('data.ingredients.0.missing_quantity', '0.2000');
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '2.3000']);
        $this->assertDatabaseCount('sales', 0);
        $this->getJson($url.'9')->assertConflict();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertNotFound();
    }

    public function test_availability_distinguishes_unknown_disabled_and_consumed(): void
    {
        [$order, $ticket] = $this->work();
        $url = '/api/v1/inventory-consumption/orders/'.$order['id'].'/availability?revision=';
        $this->getJson($url.$order['revision'])->assertConflict();
        $fresh = $this->getJson('/api/v1/orders/'.$order['id'])->assertOk()->json('data');
        $this->getJson($url.$fresh['revision'])->assertOk()->assertJsonPath('data.status', 'disabled');
        $this->enable()->assertOk();
        $this->getJson($url.$fresh['revision'])->assertOk()->assertJsonPath('data.status', 'incomplete')->assertJsonCount(1, 'data.issues');
        $this->recipe();
        $this->stock();
        $this->getJson($url.$fresh['revision'])->assertOk()->assertJsonPath('data.status', 'ready');
        $this->start($ticket)->assertOk();
        $fresh = $this->getJson('/api/v1/orders/'.$order['id'])->assertOk()->json('data');
        $this->getJson($url.$fresh['revision'])->assertOk()->assertJsonPath('data.status', 'nothing_pending')->assertJsonPath('data.skipped_consumed_lines', 1)->assertJsonCount(0, 'data.ingredients')->assertJsonMissingPath('data.cost_snapshot');
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Pedidos sin inventario', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['orders.view', 'recipes.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url.$fresh['revision'])->assertForbidden();
    }

    public function test_availability_consolidates_physical_rounding_per_line_and_tenant_isolation(): void
    {
        $this->recipe('1000', 3);
        $this->stock('0.6667');
        $this->enable()->assertOk();
        $line = ['product_id' => $this->product, 'product_revision' => 2, 'quantity' => 1, 'expected_unit_price' => '18000'];
        $order = $this->postJson('/api/v1/orders', [...$this->key(), 'branch_id' => $this->branch, 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [[...$line, 'notes' => 'Primera pizza'], [...$line, 'notes' => 'Segunda pizza']]])->assertCreated()->json('data');
        $url = '/api/v1/inventory-consumption/orders/'.$order['id'].'/availability?revision='.$order['revision'];
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'shortage')->assertJsonPath('data.ingredients.0.required_quantity', '0.6668')->assertJsonPath('data.ingredients.0.missing_quantity', '0.0001');
        $other = $this->company('availability-other@example.test');
        $this->actingAs($other);
        $this->getJson($url)->assertNotFound();
        $this->assertDatabaseCount('inventory_consumptions', 0);
    }

    public function test_stabilization_prior_availability_does_not_reserve_stock_and_recovery_allows_exact_retry(): void
    {
        $this->recipe();
        $this->stock('0.5');
        $this->enable()->assertOk();
        [$first, $firstTicket] = $this->work();
        [$second, $secondTicket] = $this->work();
        $second = $this->getJson('/api/v1/orders/'.$second['id'])->assertOk()->json('data');
        $url = '/api/v1/inventory-consumption/orders/'.$second['id'].'/availability?revision='.$second['revision'];
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'ready');
        $this->start($firstTicket)->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'shortage');
        $body = [...$this->key(), 'revision' => 1, 'status' => 'preparing'];
        $this->start($secondTicket, $body)->assertUnprocessable();
        $this->assertDatabaseHas('kitchen_tickets', ['id' => $secondTicket['id'], 'status' => 'new', 'revision' => 1]);
        $entry = $this->getJson('/api/v1/inventory-consumption?branch_id='.$this->branch)->assertOk()->json('data.0.entries.0');
        $this->postJson('/api/v1/inventory-consumption/entries/'.$entry['id'].'/resolutions', [...$this->key(), 'revision' => 0, 'expected_remaining' => '0.5', 'quantity' => '0.5', 'kind' => 'recover', 'confirmed_quantity' => true, 'reason' => 'Ingrediente no preparado devuelto fisicamente'])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'ready');
        $this->start($secondTicket, $body)->assertOk();
        $this->start($secondTicket, $body)->assertOk();
        $this->assertDatabaseCount('inventory_consumptions', 2);
        $this->assertDatabaseCount('inventory_consumption_resolutions', 1);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '0.0000']);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_stabilization_corrected_consumed_line_is_excluded_from_availability(): void
    {
        $this->recipe();
        $this->stock();
        $this->enable()->assertOk();
        [$order, $ticket] = $this->work(2, true);
        $this->start($ticket)->assertOk();
        $fresh = $this->getJson('/api/v1/orders/'.$order['id'])->assertOk()->json('data');
        $this->postJson('/api/v1/orders/'.$order['id'].'/item-changes', [...$this->key(), 'order_revision' => $fresh['revision'], 'delivery_revision' => $fresh['delivery_revision'], 'item_id' => $order['items'][0]['id'], 'action' => 'correct', 'quantity' => 1, 'notes' => 'Sin oregano', 'reason' => 'Correccion posterior a preparacion'])->assertOk();
        $fresh = $this->getJson('/api/v1/orders/'.$order['id'])->assertOk()->json('data');
        $this->getJson('/api/v1/inventory-consumption/orders/'.$order['id'].'/availability?revision='.$fresh['revision'])->assertOk()->assertJsonPath('data.status', 'nothing_pending')->assertJsonPath('data.skipped_consumed_lines', 1)->assertJsonCount(0, 'data.ingredients');
        $this->assertDatabaseCount('inventory_consumptions', 1);
        $this->assertDatabaseCount('inventory_consumption_aliases', 1);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.5000']);
    }

    public function test_stabilization_fefo_expiry_uses_receipt_timezone_and_includes_today(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'));
        $this->recipe();
        $this->assignedLot('HOY-BOGOTA', '1', '2026-12-01');
        $this->enable(['allow_fefo' => true, 'allow_unassigned' => false])->assertOk();
        [$order] = $this->work(2, false, false);
        $url = '/api/v1/inventory-consumption/orders/'.$order['id'].'/availability?revision='.$order['revision'];
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.ingredients.0.available_quantity', '1.0000');
        $this->travelTo(CarbonImmutable::parse('2026-12-02 05:01:00', 'UTC'));
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'shortage')->assertJsonPath('data.ingredients.0.available_quantity', '0.0000');
        $this->assertDatabaseHas('inventory_lot_balances', ['quantity' => '1.0000']);
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $this->travelBack();
    }

    public function test_capacity_exact_fraction_is_not_divided_by_rounded_single_unit_requirement(): void
    {
        $recipe = $this->recipe('1000', 3);
        $this->stock('1');
        $this->enable()->assertOk();
        $url = '/api/v1/inventory-consumption/recipes/'.$recipe['recipe_id'].'/capacity?branch_id='.$this->branch.'&revision=1';
        $this->getJson($url)->assertOk()->assertJsonPath('data.capacity', '3')->assertJsonPath('data.status', 'available')->assertJsonPath('data.ingredients.0.available_quantity', '1.0000')->assertJsonMissingPath('data.cost_snapshot');
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.0000']);
        $this->getJson($url.'9')->assertConflict();
        $other = $this->company('capacity-other@example.test');
        $this->actingAs($other);
        $this->getJson($url)->assertNotFound();
    }

    public function test_capacity_considers_every_ingredient_and_disabled_policy(): void
    {
        $recipe = $this->recipe('200');
        $this->stock('2');
        $url = '/api/v1/inventory-consumption/recipes/'.$recipe['recipe_id'].'/capacity?branch_id='.$this->branch.'&revision=1';
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'disabled')->assertJsonPath('data.capacity', null);
        $this->enable()->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.capacity', '10');
        $cheese = $this->postJson('/api/v1/inventory/items', [...$this->key(), 'name' => 'Queso', 'code' => 'QUESO', 'unit' => 'kg'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/inventory/items/'.$cheese.'/movements', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'expected_quantity' => '0', 'quantity' => '0.3', 'direction' => 'in', 'reason' => 'Recepcion fisica confirmada'])->assertOk();
        $this->putJson('/api/v1/recipes/'.$recipe['recipe_id'], [...$this->key(), 'revision' => 1, 'kind' => 'product', 'product_id' => $this->product, 'product_revision' => 2, 'name' => 'Pizza con queso', 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => 1, 'waste_percent' => '0', 'is_active' => true, 'reason' => 'Receta completa', 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '200', 'unit' => 'g'], ['inventory_item_id' => $cheese, 'quantity' => '100', 'unit' => 'g']]])->assertOk();
        $url = '/api/v1/inventory-consumption/recipes/'.$recipe['recipe_id'].'/capacity?branch_id='.$this->branch.'&revision=2';
        $this->getJson($url)->assertOk()->assertJsonPath('data.capacity', '3');

        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertNotFound();
    }

    public function test_dispatch_policy_warn_requires_acknowledgement_without_stock_permission_or_double_consumption(): void
    {
        $this->recipe();
        $this->enable(['dispatch_stock_check' => 'warn'])->assertOk();
        [$order] = $this->work(2, false, false);
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Envio autorizado', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['orders.view', 'orders.manage'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $originalRole = $this->owner->role_id;
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson('/api/v1/orders/'.$order['id'].'/kitchen-preview')->assertOk()->assertJsonPath('data.stock_check.requires_confirmation', true)->assertJsonMissingPath('data.stock_check.ingredients')->assertJsonMissingPath('data.stock_check.available_quantity');
        $url = '/api/v1/orders/'.$order['id'].'/kitchen-dispatch';
        $body = [...$this->key(), 'order_revision' => $order['revision'], 'stock_policy_revision' => 1];
        $this->postJson($url, $body)->assertUnprocessable();
        $this->assertDatabaseCount('kitchen_dispatches', 0);
        $body['acknowledge_stock_warning'] = true;
        $ticket = $this->postJson($url, $body)->assertCreated()->json('data.tickets.0');
        $this->postJson($url, $body)->assertCreated();
        $this->assertDatabaseCount('kitchen_dispatches', 1);
        $this->assertDatabaseCount('inventory_consumptions', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $record = app(TenantContext::class)->run($this->owner->tenant_id, fn () => KitchenDispatch::firstOrFail());
        $this->assertSame($this->owner->id, $record->stock_check['acknowledged_by']);
        $this->owner->role_id = $originalRole;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->start($ticket)->assertUnprocessable();
        $this->assertDatabaseHas('kitchen_tickets', ['id' => $ticket['id'], 'status' => 'new']);
    }

    public function test_dispatch_policy_block_rechecks_stock_and_policy_revision_preserving_order(): void
    {
        $this->recipe();
        $this->enable(['dispatch_stock_check' => 'block'])->assertOk();
        [$order] = $this->work(2, false, false);
        $url = '/api/v1/orders/'.$order['id'].'/kitchen-dispatch';
        $body = [...$this->key(), 'order_revision' => $order['revision'], 'stock_policy_revision' => 1, 'acknowledge_stock_warning' => true];
        $this->postJson($url, $body)->assertUnprocessable();
        $this->assertDatabaseCount('kitchen_dispatches', 0);
        $this->assertDatabaseHas('orders', ['id' => $order['id'], 'revision' => $order['revision'], 'status' => 'open']);
        $this->stock();
        $this->enable(['revision' => 1, 'dispatch_stock_check' => 'block'])->assertOk();
        $this->postJson($url, $body)->assertConflict();
        $body['stock_policy_revision'] = 2;
        $ticket = $this->postJson($url, $body)->assertCreated()->json('data.tickets.0');
        $this->start($ticket)->assertOk();
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.5000']);
    }

    public function test_dispatch_policy_checks_only_new_lines_and_low_capacity_threshold_is_configured(): void
    {
        $recipe = $this->recipe();
        $this->stock('0.5');
        $this->enable(['dispatch_stock_check' => 'block', 'low_capacity_threshold' => 2])->assertOk();
        [$order] = $this->work(2, true, false);
        $this->postJson('/api/v1/orders/'.$order['id'].'/kitchen-dispatch', [...$this->key(), 'order_revision' => $order['revision'], 'stock_policy_revision' => 1])->assertCreated();
        $fresh = $this->getJson('/api/v1/orders/'.$order['id'])->assertOk()->json('data');
        $fresh = $this->postJson('/api/v1/orders', [...$this->key(), 'append_order_id' => $order['id'], 'order_revision' => $fresh['revision'], 'delivery_revision' => $fresh['delivery_revision'], 'branch_id' => $this->branch, 'channel' => 'delivery', 'currency' => 'COP', 'items' => [['product_id' => $this->product, 'product_revision' => 2, 'quantity' => 1, 'expected_unit_price' => '18000']]])->assertCreated()->json('data');
        $this->getJson('/api/v1/orders/'.$order['id'].'/kitchen-preview')->assertOk()->assertJsonPath('data.stock_check.blocked', false)->assertJsonCount(1, 'data.lines');
        $this->postJson('/api/v1/orders/'.$order['id'].'/kitchen-dispatch', [...$this->key(), 'order_revision' => $fresh['revision'], 'stock_policy_revision' => 1])->assertCreated();
        $this->assertDatabaseCount('kitchen_tickets', 2);
        $this->getJson('/api/v1/inventory-consumption/recipes/'.$recipe['recipe_id'].'/capacity?branch_id='.$this->branch.'&revision=1')->assertOk()->assertJsonPath('data.capacity', '2')->assertJsonPath('data.status', 'low_stock');
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '0.5000']);
        $this->assertDatabaseCount('inventory_consumptions', 0);
    }

    public function test_dispatch_policy_changes_are_atomic_revisioned_and_scoped(): void
    {
        $body = [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'is_enabled' => true, 'allow_unassigned' => true, 'dispatch_stock_check' => 'block', 'low_capacity_threshold' => 5, 'reason' => 'Politica autorizada de preparacion'];
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.consumption.policy') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $url = '/api/v1/inventory-consumption/policy';
        $this->putJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('inventory_consumption_policies', 0);
        $fail = false;
        $this->putJson($url, $body)->assertOk()->assertJsonPath('data.revision', 1)->assertJsonPath('data.dispatch_stock_check', 'block');
        $this->putJson($url, $body)->assertOk()->assertJsonPath('data.revision', 1);
        $this->putJson($url, [...$body, 'low_capacity_threshold' => 6])->assertConflict();
        $this->putJson($url, [...$body, ...$this->key()])->assertConflict();
        $this->putJson($url, [...$body, ...$this->key(), 'revision' => 1, 'low_capacity_threshold' => 0])->assertUnprocessable();
        $this->putJson($url, [...$body, ...$this->key(), 'revision' => 1, 'is_enabled' => false])->assertUnprocessable();
        $this->assertDatabaseHas('inventory_consumption_policies', ['revision' => 1, 'low_capacity_threshold' => 5, 'dispatch_stock_check' => 'block']);
        $other = $this->company('policy-other@example.test');
        $this->actingAs($other);
        $this->putJson($url, [...$body, ...$this->key()])->assertNotFound();
    }

    private function reportUrl(string $from, string $to): string
    {
        return '/api/v1/inventory-consumption/report?branch_id='.$this->branch.'&from='.$from.'&to='.$to.'&expected_timezone=America%2FBogota';
    }

    public function test_consumption_report_separates_event_dates_and_never_double_subtracts_waste(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00', 'America/Bogota'));
        $entry = $this->consumedEntry();
        $path = '/api/v1/inventory-consumption/entries/'.$entry['id'].'/resolutions';
        $base = ['quantity' => '0.2', 'confirmed_quantity' => true, 'reason' => 'Destino fisico confirmado'];
        $this->postJson($path, [...$this->key(), ...$base, 'revision' => 0, 'expected_remaining' => '0.5', 'kind' => 'waste'])->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'America/Bogota'));
        $this->postJson($path, [...$this->key(), ...$base, 'quantity' => '0.1', 'revision' => 1, 'expected_remaining' => '0.3', 'kind' => 'recover'])->assertOk();
        $this->getJson($this->reportUrl('2026-12-01', '2026-12-01'))->assertOk()->assertJsonPath('data.0.consumed_quantity', '0.5000')->assertJsonPath('data.0.waste_quantity', '0.2000')->assertJsonPath('data.0.recovered_quantity', '0.0000')->assertJsonPath('data.0.net_outflow_quantity', '0.5000');
        $this->getJson($this->reportUrl('2026-12-02', '2026-12-02'))->assertOk()->assertJsonPath('data.0.consumed_quantity', '0.0000')->assertJsonPath('data.0.recovered_quantity', '0.1000')->assertJsonPath('data.0.net_outflow_quantity', '-0.1000');
        $this->getJson($this->reportUrl('2026-12-01', '2026-12-02'))->assertOk()->assertJsonPath('summary.0.net_outflow_quantity', '0.4000')->assertJsonMissingPath('data.0.cost_snapshot');
        $this->getJson($this->reportUrl('2026-12-02', '2026-12-01'))->assertUnprocessable();
        $this->getJson($this->reportUrl('2026-01-01', '2026-12-01'))->assertUnprocessable();
        $this->getJson(str_replace('America%2FBogota', 'UTC', $this->reportUrl('2026-12-01', '2026-12-02')))->assertConflict();
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.6000']);
        $this->assertDatabaseCount('inventory_consumption_resolutions', 2);
        $this->assertDatabaseCount('sales', 0);
        $this->travelBack();
    }

    public function test_consumption_report_paginates_ranking_and_keeps_period_totals_separate_by_unit(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00', 'America/Bogota'));
        $ingredients = [];
        for ($i = 0; $i < 21; $i++) {
            $unit = $i === 20 ? 'l' : 'kg';
            $id = $this->postJson('/api/v1/inventory/items', [...$this->key(), 'name' => 'Insumo '.$i, 'code' => 'I'.$i, 'unit' => $unit])->assertCreated()->json('data.id');
            $this->postJson('/api/v1/inventory/items/'.$id.'/movements', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'expected_quantity' => '0', 'quantity' => '2', 'direction' => 'in', 'reason' => 'Recepcion fisica confirmada'])->assertOk();
            $ingredients[] = ['inventory_item_id' => $id, 'quantity' => '1', 'unit' => $unit];
        }
        $this->postJson('/api/v1/recipes', [...$this->key(), 'revision' => 0, 'kind' => 'product', 'product_id' => $this->product, 'product_revision' => 2, 'name' => 'Receta de reporte', 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => 1, 'waste_percent' => '0', 'is_active' => true, 'reason' => 'Receta verificada', 'ingredients' => $ingredients])->assertCreated();
        $this->enable()->assertOk();
        [, $ticket] = $this->work();
        $this->start($ticket)->assertOk();
        $url = $this->reportUrl('2026-12-01', '2026-12-01');
        $this->getJson($url)->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 21)->assertJsonPath('summary.0.unit', 'kg')->assertJsonPath('summary.0.consumed_quantity', '40.0000')->assertJsonPath('summary.1.unit', 'l')->assertJsonPath('summary.1.consumed_quantity', '2.0000')->assertJsonPath('data.19.rank_in_unit', 20);
        $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.rank_in_unit', 1)->assertJsonPath('data.0.unit', 'l')->assertJsonPath('summary.0.consumed_quantity', '40.0000');
        $this->assertDatabaseCount('inventory_consumption_entries', 21);
        $this->travelBack();
    }

    public function test_consumption_report_permissions_and_scopes_do_not_expose_costs(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00', 'America/Bogota'));
        $this->consumedEntry();
        $url = $this->reportUrl('2026-12-01', '2026-12-01');
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Reporte fisico', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['recipes.view', 'inventory.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.cost_snapshot')->assertJsonMissingPath('data.0.order_id');
        $other = $this->company('report-other@example.test');
        $this->actingAs($other);
        $this->getJson($url)->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertNotFound();
        $this->travelBack();
    }

    public function test_consumption_report_business_day_boundaries_use_company_timezone(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'));
        $this->consumedEntry();
        $this->travelTo(CarbonImmutable::parse('2026-12-02 05:00:00', 'UTC'));
        [, $ticket] = $this->work();
        $this->start($ticket)->assertOk();
        $this->getJson($this->reportUrl('2026-12-01', '2026-12-01'))->assertOk()->assertJsonPath('summary.0.consumed_quantity', '0.5000');
        $this->getJson($this->reportUrl('2026-12-02', '2026-12-02'))->assertOk()->assertJsonPath('summary.0.consumed_quantity', '0.5000');
        $this->getJson($this->reportUrl('2026-12-01', '2026-12-02'))->assertOk()->assertJsonPath('summary.0.consumed_quantity', '1.0000');
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.0000']);
        $this->travelBack();
    }

    public function test_physical_unit_fractions_are_rejected_without_stock_mutations(): void
    {
        $this->expectException(HttpException::class);
        RecipeFraction::consumption(['1', '2'], 'unit');
    }
}
