<?php

namespace App\Domains\Inventory;

use App\Domains\Identity\Audit;
use App\Models\Branch;
use App\Models\InventoryConsumption;
use App\Models\InventoryConsumptionAlias;
use App\Models\InventoryConsumptionPolicy;
use App\Models\InventoryItem;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketLine;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Recipe;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

final class PreparationConsumption
{
    public function source(int $itemId): ?InventoryConsumption
    {
        return InventoryConsumption::where('order_item_id', $itemId)->first() ?? (($alias = InventoryConsumptionAlias::where('order_item_id', $itemId)->first()) ? InventoryConsumption::findOrFail($alias->inventory_consumption_id) : null);
    }

    // Solo desde la transaccion idempotente de KitchenWorkflow, nunca desde un DTO de stock.
    public function start(User $actor, KitchenTicket $ticket, string $key): void
    {
        Gate::authorize('kitchen.view');
        Gate::authorize('kitchen.operate');
        $policy = InventoryConsumptionPolicy::where('branch_id', $ticket->branch_id)->first();
        if (! $policy?->is_enabled) {
            return;
        }
        abort_unless($ticket->status === 'new' && ($policy->allow_unassigned || $policy->allow_fefo), 409, 'La politica requiere un origen de stock autorizado.');
        abort_unless(Branch::findOrFail($ticket->branch_id)->is_active, 409, 'La sucursal esta inactiva.');
        $order = Order::findOrFail($ticket->order_id);
        $now = CarbonImmutable::now();
        $lines = $ticket->lines()->whereDoesntHave('itemChange')->orderBy('id')->get();
        foreach ($lines as $line) {
            if ($this->source($line->order_item_id)) {
                continue;
            }
            $item = OrderItem::where('order_id', $order->id)->findOrFail($line->order_item_id);
            abort_unless($item->quantity === (int) $line->snapshot['quantity'], 409, 'La cantidad de cocina no coincide con el pedido.');
            $this->consumeItem($actor, $order, $item, $policy, $key, 'kitchen_start', $now, $ticket, $line);
        }
    }

    // Solo desde transiciones autorizadas bajo Tenant/Order locks; no crea comandas ficticias.
    public function withoutKitchen(User $actor, Order $order, string $key, bool $handoff = false): void
    {
        $event = $handoff ? 'delivery_handoff' : 'order_delivered';
        $policy = InventoryConsumptionPolicy::where('branch_id', $order->branch_id)->first();
        if (! $policy?->is_enabled || ! $policy->consume_without_kitchen) {
            return;
        }
        app(InventoryOperations::class)->authorizeConsumption($actor, $event);
        abort_unless(($handoff && $order->channel === 'delivery') || (! $handoff && $order->channel !== 'delivery'), 409, 'El evento de consumo no corresponde al canal.');
        // Un pedido con comandas conserva exclusivamente su flujo de cocina, incluso historicas.
        if (KitchenTicket::where('order_id', $order->id)->exists()) {
            return;
        }
        abort_unless($order->status === 'ready' || ($handoff && $order->status === 'delivered'), 409, 'El pedido debe estar listo antes de entregarlo.');
        abort_unless(Branch::findOrFail($order->branch_id)->is_active && ($policy->allow_fefo || $policy->allow_unassigned), 409, 'Revisa sucursal y origenes autorizados de consumo.');
        $now = CarbonImmutable::now();
        foreach ($order->items()->orderBy('id')->get() as $item) {
            if (! $this->source($item->id)) {
                $this->consumeItem($actor, $order, $item, $policy, $key, $event, $now);
            }
        }
    }

    private function consumeItem(User $actor, Order $order, OrderItem $item, InventoryConsumptionPolicy $policy, string $key, string $event, CarbonImmutable $now, ?KitchenTicket $ticket = null, ?KitchenTicketLine $line = null): void
    {
        $recipe = Recipe::where('kind', 'product')->where('product_id', $item->product_id)->where('variant_id', $item->variant_id)->with('current')->first();
        abort_unless($recipe?->current?->is_active, 422, 'Configura una receta activa para '.$item->product_name.' y su variante antes de preparar.');
        $version = $recipe->current;
        $options = [];
        foreach ($item->modifiers_snapshot ?? [] as $group) {
            foreach ($group['options'] ?? [] as $option) {
                $options[] = (int) $option['id'];
            }
        }
        $plan = app(RecipeRequirements::class)->line($version, $item->quantity, $options, true);
        abort_unless($plan['complete'], 422, 'Configura las reglas de ingredientes de las opciones de '.$item->product_name.' antes de preparar.');
        $cost = app(RecipeCosting::class)->ingredients($plan['ingredients'], $order->branch_id, $now, $order->currency);
        unset($cost['raw_known_cost']);
        $cost['basis'] = 'Costo registrado al confirmar consumo, sobre cantidades fisicas descontadas. Desconocido no equivale a cero.';
        $root = InventoryConsumption::create(['branch_id' => $order->branch_id, 'order_id' => $order->id, 'order_item_id' => $item->id, 'kitchen_ticket_id' => $ticket?->id, 'kitchen_ticket_line_id' => $line?->id, 'recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'actor_id' => $actor->id, 'inventory_consumption_policy_id' => $policy->id, 'ordered_quantity' => $item->quantity, 'operation_key' => $key, 'event' => $event, 'policy_revision' => $policy->revision, 'recipe_snapshot' => ['version' => $version->only('name', 'version', 'yield_quantity', 'yield_unit', 'portions', 'waste_percent'), 'product' => $item->only('product_id', 'variant_id', 'product_name', 'variant_name', 'quantity'), 'requirements' => $plan, 'policy' => ['allow_unassigned' => $policy->allow_unassigned, 'allow_fefo' => $policy->allow_fefo, 'consume_without_kitchen' => $policy->consume_without_kitchen, 'stock_pool' => $policy->allow_fefo ? 'fefo_then_authorized_unassigned' : 'unassigned', 'event' => $event, 'rounding' => 'ceil_per_item_base4', 'unit_fractions' => 'reject']], 'cost_snapshot' => $cost, 'created_at' => $now]);
        $costRows = collect($cost['ingredients'])->keyBy('inventory_item_id');
        foreach ($plan['ingredients'] as $ingredient) {
            $allocations = app(InventoryOperations::class)->consumePreparation($actor, InventoryItem::findOrFail($ingredient['inventory_item_id']), $order->branch_id, $ingredient['quantity'], $policy->allow_fefo, $policy->allow_unassigned, $event);
            foreach ($allocations as $allocation) {
                $movement = $allocation['movement'];
                $root->entries()->create(['branch_id' => $order->branch_id, 'order_id' => $order->id, 'inventory_item_id' => $ingredient['inventory_item_id'], 'inventory_movement_id' => $movement->id, 'inventory_item_cost_id' => $costRows->get($ingredient['inventory_item_id'])['cost_id'] ?? null, 'quantity' => $movement->quantity, 'unit' => $ingredient['unit'], 'item_name' => $ingredient['name'], 'stock_pool' => $allocation['stock_pool']]);
            }
        }
        Audit::record('inventory.consumption.recorded', 'Se registro un consumo de ingredientes.', $actor, ['consumption_id' => $root->id, 'ticket_id' => $ticket?->id, 'order_item_id' => $item->id, 'recipe_version_id' => $version->id, 'event' => $event]);
    }

    public function carry(User $actor, OrderItem $original, ?OrderItem $replacement, string $reason): void
    {
        if (! $replacement || ! ($root = $this->source($original->id))) {
            return;
        }
        abort_unless($replacement->order_id === $root->order_id && $replacement->product_id === $original->product_id && $replacement->quantity <= $original->quantity, 409, 'La correccion no corresponde al consumo original.');
        InventoryConsumptionAlias::create(['branch_id' => $root->branch_id, 'order_id' => $root->order_id, 'order_item_id' => $replacement->id, 'inventory_consumption_id' => $root->id, 'actor_id' => $actor->id, 'reason' => mb_substr($reason, 0, 250), 'created_at' => now()]);
        Audit::record('inventory.consumption.carried', 'La correccion conserva el consumo original; no repone ni descuenta ingredientes.', $actor, ['consumption_id' => $root->id, 'replacement_item_id' => $replacement->id]);
    }
}
