<?php

namespace App\Domains\Inventory;

use App\Models\Branch;
use App\Models\InventoryConsumptionPolicy;
use App\Models\Order;
use App\Models\Recipe;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class PreparationAvailability
{
    public function order(Order $order, int $revision): array
    {
        foreach (['recipes.view', 'inventory.view', 'orders.view'] as $permission) {
            Gate::authorize($permission);
        }

        return $this->evaluate($order, $revision);
    }

    // Solo para el control operativo de envio; IDs derivados del pedido en servidor.
    public function dispatch(Order $order, array $itemIds): array
    {
        Gate::authorize('orders.view');
        Gate::authorize('orders.manage');

        return $this->evaluate($order, $order->revision, $itemIds);
    }

    private function evaluate(Order $order, int $revision, ?array $itemIds = null): array
    {
        return DB::transaction(function () use ($order, $revision, $itemIds) {
            $order = Order::findOrFail($order->id);
            abort_unless($order->revision === $revision, 409, 'El pedido cambió. Actualiza la consulta.');
            $branch = Branch::findOrFail($order->branch_id);
            $policy = InventoryConsumptionPolicy::where('branch_id', $branch->id)->first();
            $now = CarbonImmutable::now();
            $result = ['order_id' => $order->id, 'order_revision' => $order->revision, 'policy_revision' => $policy?->revision ?? 0, 'checked_at' => $now->toIso8601String(), 'status' => 'disabled', 'skipped_consumed_lines' => 0, 'ingredients' => [], 'issues' => [], 'basis' => 'Consulta puntual de recetas actuales y stock autorizado. No reserva ingredientes ni garantiza disponibilidad futura. Se redondea por línea como al consumir; no incluye costos.'];
            if (! $branch->is_active || in_array($order->status, ['cancelled', 'delivered'], true)) {
                return [...$result, 'status' => 'finalized'];
            }
            if (! $policy?->is_enabled || (! $policy->allow_fefo && ! $policy->allow_unassigned)) {
                return $result;
            }
            $items = $order->items()->when($itemIds !== null, fn ($q) => $q->whereIn('id', $itemIds))->orderBy('id')->limit(1001)->get();
            abort_if($items->count() > 1000, 422, 'Consulta pedidos de hasta 1000 líneas.');
            $needs = [];
            $pending = 0;
            foreach ($items as $item) {
                if (app(PreparationConsumption::class)->source($item->id)) {
                    $result['skipped_consumed_lines']++;

                    continue;
                }
                $pending++;
                $recipe = Recipe::where('kind', 'product')->where('product_id', $item->product_id)->where('variant_id', $item->variant_id)->with('current')->first();
                if (! $recipe?->current?->is_active) {
                    $result['issues'][] = ['order_item_id' => $item->id, 'name' => $item->product_name, 'reason' => 'Sin receta activa para el producto y su variante.'];

                    continue;
                }
                $options = [];
                foreach ($item->modifiers_snapshot ?? [] as $group) {
                    foreach ($group['options'] ?? [] as $option) {
                        $options[] = (int) $option['id'];
                    }
                }
                try {
                    $plan = app(RecipeRequirements::class)->line($recipe->current, $item->quantity, $options, true);
                } catch (HttpException $error) {
                    if ($error->getStatusCode() !== 422) {
                        throw $error;
                    }
                    $result['issues'][] = ['order_item_id' => $item->id, 'name' => $item->product_name, 'reason' => $error->getMessage()];

                    continue;
                }
                if (! $plan['complete']) {
                    $result['issues'][] = ['order_item_id' => $item->id, 'name' => $item->product_name, 'reason' => 'Faltan reglas de ingredientes para las opciones seleccionadas.'];

                    continue;
                }
                foreach ($plan['ingredients'] as $row) {
                    $id = $row['inventory_item_id'];
                    $needs[$id] ??= ['inventory_item_id' => $id, 'name' => $row['name'], 'unit' => $row['unit'], 'required_quantity' => '0.0000'];
                    $needs[$id]['required_quantity'] = bcadd($needs[$id]['required_quantity'], $row['quantity'], 4);
                }
            }
            $short = false;
            foreach ($needs as $id => $need) {
                $stock = app(PreparationStock::class)->available($branch->id, $id, $policy->allow_fefo, $policy->allow_unassigned, $now);
                $missing = bcsub($need['required_quantity'], $stock['available_quantity'], 4);
                $missing = bccomp($missing, '0', 4) > 0 ? $missing : '0.0000';
                $short = $short || $missing !== '0.0000';
                $result['ingredients'][] = [...$need, ...$stock, 'missing_quantity' => $missing];
            }
            $result['status'] = $result['issues'] ? 'incomplete' : ($pending === 0 ? 'nothing_pending' : ($short ? 'shortage' : 'ready'));

            return $result;
        });
    }
}
