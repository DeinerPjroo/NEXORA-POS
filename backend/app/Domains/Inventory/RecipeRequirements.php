<?php

namespace App\Domains\Inventory;

use App\Models\Order;
use App\Models\Recipe;
use App\Models\RecipeVersion;

final class RecipeRequirements
{
    public function line(RecipeVersion $version, int $quantity, array $optionIds, bool $physical = false): array
    {
        $base = [];
        foreach ($physical ? app(RecipeExpansion::class)->fractions($version) : app(RecipeExpansion::class)->expand($version) as $row) {
            if ($physical) {
                $row['fraction'] = RecipeFraction::multiply($row['fraction'], ['1', (string) $version->portions]);
                $row['quantity'] = bcdiv($row['fraction'][0], $row['fraction'][1], 12);
            } else {
                $row['quantity'] = bcdiv($row['quantity'], (string) $version->portions, 12);
            }
            $base[$row['inventory_item_id']] = $row;
        }
        $version->loadMissing('modifierRules.effects');
        $rules = $version->modifierRules->keyBy('modifier_option_id');
        $removed = [];
        $added = [];
        $unknown = [];
        $applied = [];
        foreach (array_unique($optionIds) as $optionId) {
            $rule = $rules->get($optionId);
            if (! $rule) {
                $unknown[] = $optionId;

                continue;
            }
            $applied[] = ['rule_id' => $rule->id, 'modifier_option_id' => $optionId, 'mode' => $rule->mode];
            foreach ($rule->effects as $effect) {
                $id = $effect->inventory_item_id;
                $base[$id] ??= ['inventory_item_id' => $id, 'name' => $effect->item_name, 'unit' => $effect->base_unit, 'quantity' => '0.000000000000', ...($physical ? ['fraction' => ['0', '1']] : [])];
                if ($effect->direction === 'remove') {
                    $removed[$id] = bcadd($removed[$id] ?? '0', $effect->base_quantity, 12);
                } else {
                    $added[$id] = bcadd($added[$id] ?? '0', $effect->base_quantity, 12);
                }
            }
        }
        foreach ($base as $id => &$row) {
            if ($physical) {
                $remove = RecipeFraction::decimal($removed[$id] ?? '0');
                abort_if(RecipeFraction::compare($remove, $row['fraction']) > 0, 422, 'Las opciones seleccionadas retiran mas ingredientes de los incluidos. Revisa las reglas.');
                $remove[0] = '-'.$remove[0];
                $fraction = RecipeFraction::multiply(RecipeFraction::add(RecipeFraction::add($row['fraction'], $remove), RecipeFraction::decimal($added[$id] ?? '0')), [(string) $quantity, '1']);
                $row['fraction'] = $fraction;
                $row['quantity'] = RecipeFraction::consumption($fraction, $row['unit']);

                continue;
            }
            abort_if(bccomp($removed[$id] ?? '0', $row['quantity'], 12) > 0, 422, 'Las opciones seleccionadas retiran mas ingredientes de los incluidos. Revisa las reglas.');
            $row['quantity'] = bcmul(bcadd(bcsub($row['quantity'], $removed[$id] ?? '0', 12), $added[$id] ?? '0', 12), (string) $quantity, 12);
            abort_if(bccomp($row['quantity'], '999999999999999.9999', 12) > 0, 422, 'Los ingredientes superan el limite de cantidades.');
        }
        unset($row);
        ksort($base);

        return ['recipe_version_id' => $version->id, 'recipe_version' => $version->version, 'rules' => $applied, 'unmapped_options' => $unknown, 'complete' => $unknown === [], 'ingredients' => array_values(array_filter($base, fn ($row) => bccomp($row['quantity'], '0', 12) > 0))];
    }

    public function order(Order $order): array
    {
        // Order.items ya excluye correcciones y contiene hojas reales de combos. Nunca sumar cabeceras.
        $items = $order->items()->orderBy('id')->limit(1001)->get();
        abort_if($items->count() > 1000, 422, 'Consulta pedidos de hasta 1000 lineas para este desglose.');
        $recipes = Recipe::where('kind', 'product')->whereIn('product_id', $items->pluck('product_id'))->with('current.modifierRules.effects')->get()->keyBy(fn ($r) => $r->product_id.':'.($r->variant_id ?? 0));
        $lines = [];
        $totals = [];
        $complete = true;
        foreach ($items as $item) {
            $recipe = $recipes->get($item->product_id.':'.($item->variant_id ?? 0));
            if (! $recipe?->current?->is_active) {
                $lines[] = ['order_item_id' => $item->id, 'name' => $item->product_name, 'complete' => false, 'reason' => 'Sin receta activa para este producto y variante.'];
                $complete = false;

                continue;
            }
            $options = [];
            foreach ($item->modifiers_snapshot ?? [] as $group) {
                foreach ($group['options'] ?? [] as $option) {
                    $options[] = (int) $option['id'];
                }
            }
            $plan = $this->line($recipe->current, $item->quantity, $options);
            $complete = $complete && $plan['complete'];
            $lines[] = ['order_item_id' => $item->id, 'name' => $item->product_name, 'quantity' => $item->quantity, 'combo_id' => $item->order_combo_id, ...$plan];
            foreach ($plan['ingredients'] as $row) {
                $id = $row['inventory_item_id'];
                if (! isset($totals[$id])) {
                    $totals[$id] = [...$row, 'quantity' => '0.000000000000'];
                }$totals[$id]['quantity'] = bcadd($totals[$id]['quantity'], $row['quantity'], 12);
                abort_if(bccomp($totals[$id]['quantity'], '999999999999999.9999', 12) > 0, 422, 'El pedido supera el limite de ingredientes.');
            }
        }
        ksort($totals);

        return ['order_id' => $order->id, 'order_revision' => $order->revision, 'complete' => $complete, 'lines' => $lines, 'ingredients' => array_values($totals), 'basis' => 'Estimacion con recetas actuales por porcion. No es consumo registrado ni costo historico; no modifica pedidos ni existencias.'];
    }
}
