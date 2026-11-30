<?php

namespace App\Domains\Inventory;

use App\Models\Recipe;
use App\Models\RecipeVersion;

final class RecipeExpansion
{
    // Desglose teorico por rendimiento completo, escala12. No es un comando de consumo.
    public function expand(RecipeVersion $version): array
    {
        $result = [];
        $cache = [];
        $visited = 0;
        $walk = function (RecipeVersion $v, string $factor, array $path) use (&$walk, &$result, &$cache, &$visited) {
            abort_if(bccomp($factor, '0', 12) <= 0, 422, 'La proporcion de subreceta es demasiado pequena para el desglose.');
            abort_if(count($path) >= 5 || in_array($v->recipe_id, $path, true) || ++$visited > 200, 422, 'Subrecetas: ciclo, profundidad mayor a 5 o expansion excesiva.');
            $path[] = $v->recipe_id;
            $v->loadMissing('ingredients', 'components');
            foreach ($v->ingredients as $line) {
                $id = $line->inventory_item_id;
                $quantity = bcmul($line->base_quantity, $factor, 12);
                abort_if(bccomp($quantity, '0', 12) <= 0, 422, 'El desglose requiere mas precision de la permitida.');
                $result[$id] ??= ['inventory_item_id' => $id, 'name' => $line->item_name, 'unit' => $line->base_unit, 'quantity' => '0.000000000000'];
                $result[$id]['quantity'] = bcadd($result[$id]['quantity'], $quantity, 12);
                abort_if(bccomp($result[$id]['quantity'], '999999999999999.9999', 12) > 0, 422, 'El desglose supera el limite de cantidades de inventario.');
            }
            foreach ($v->components as $line) {
                $sub = $cache[$line->subrecipe_version_id] ??= RecipeVersion::findOrFail($line->subrecipe_version_id);
                $root = Recipe::findOrFail($sub->recipe_id);
                abort_unless($root->kind === 'virtual', 422, 'Solo se pueden expandir subrecetas virtuales.');
                $base = in_array($sub->yield_unit, ['g', 'kg'], true) ? 'kg' : (in_array($sub->yield_unit, ['ml', 'l'], true) ? 'l' : 'unit');
                $yield = app(RecipeUnits::class)->convert($sub->yield_quantity, $sub->yield_unit, $base);
                $walk($sub, bcdiv(bcmul($factor, $line->base_quantity, 12), $yield, 12), $path);
            }
        };
        $walk($version, '1', []);
        ksort($result);

        return array_values($result);
    }
}
