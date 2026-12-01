<?php

namespace App\Domains\Inventory;

use App\Models\Branch;
use App\Models\InventoryConsumptionPolicy;
use App\Models\Recipe;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class RecipeCapacity
{
    public function calculate(Recipe $recipe, int $branchId, int $revision): array
    {
        Gate::authorize('recipes.view');
        Gate::authorize('inventory.view');

        return DB::transaction(function () use ($recipe, $branchId, $revision) {
            $branch = Branch::findOrFail($branchId);
            $recipe = Recipe::with('current')->findOrFail($recipe->id);
            abort_unless($recipe->revision === $revision, 409, 'La receta cambió. Actualiza su consulta.');
            abort_unless($recipe->kind === 'product', 422, 'Consulta la capacidad de un producto, no de una subreceta virtual.');
            $now = CarbonImmutable::now();
            $policy = InventoryConsumptionPolicy::where('branch_id', $branch->id)->first();
            $result = ['recipe_id' => $recipe->id, 'recipe_revision' => $recipe->revision, 'branch_id' => $branch->id, 'checked_at' => $now->toIso8601String(), 'status' => 'disabled', 'capacity' => null, 'ingredients' => [], 'basis' => 'Capacidad base con receta actual, sin modificadores, para una sola línea de cantidad agrupada. No reserva stock ni sustituye comprobar el pedido con sus opciones.'];
            if (! $branch->is_active || ! $recipe->current?->is_active) {
                return [...$result, 'status' => 'incomplete', 'reason' => 'Sucursal o receta inactiva.'];
            }
            if (! $policy?->is_enabled || (! $policy->allow_fefo && ! $policy->allow_unassigned)) {
                return $result;
            }
            try {
                $plan = app(RecipeRequirements::class)->line($recipe->current, 1, [], true);
            } catch (HttpException $error) {
                if ($error->getStatusCode() !== 422) {
                    throw $error;
                }

                return [...$result, 'status' => 'incomplete', 'reason' => $error->getMessage()];
            }
            foreach ($plan['ingredients'] as $ingredient) {
                $stock = app(PreparationStock::class)->available($branch->id, $ingredient['inventory_item_id'], $policy->allow_fefo, $policy->allow_unassigned, $now);
                [$numerator, $denominator] = $ingredient['fraction'];
                // ceil(q*n/d*10000) <= stock_base4; sin division truncada por porcion.
                $availableBase4 = bcmul($stock['available_quantity'], '10000', 0);
                $capacity = bcdiv(bcmul($availableBase4, $denominator, 0), bcmul($numerator, '10000', 0), 0);
                $result['capacity'] = $result['capacity'] === null || bccomp($capacity, $result['capacity'], 0) < 0 ? $capacity : $result['capacity'];
                $result['ingredients'][] = ['name' => $ingredient['name'], 'inventory_item_id' => $ingredient['inventory_item_id'], 'unit' => $ingredient['unit'], 'available_quantity' => $stock['available_quantity'], 'capacity' => $capacity];
            }
            $result['low_capacity_threshold'] = $policy->low_capacity_threshold;
            $result['status'] = $result['capacity'] === null ? 'no_ingredients' : ($result['capacity'] === '0' ? 'shortage' : ($policy->low_capacity_threshold !== null && bccomp($result['capacity'], (string) $policy->low_capacity_threshold, 0) <= 0 ? 'low_stock' : 'available'));

            return $result;
        });
    }
}
