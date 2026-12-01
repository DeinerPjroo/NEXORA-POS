<?php

namespace App\Domains\Inventory;

use App\Models\Recipe;
use App\Models\RecipeVersion;

final class RecipeExpansion
{
    public function expand(RecipeVersion $version): array
    {
        return array_map(function ($row) {
            $row['quantity'] = bcdiv($row['fraction'][0], $row['fraction'][1], 12);
            unset($row['fraction']);
            abort_if(bccomp($row['quantity'], '0', 12) <= 0, 422, 'El desglose requiere mas precision de la permitida.');

            return $row;
        }, $this->fractions($version));
    }

    public function fractions(RecipeVersion $version): array
    {
        $result = [];
        $cache = [];
        $visited = 0;
        $walk = function (RecipeVersion $v, array $factor, array $path) use (&$walk, &$result, &$cache, &$visited) {
            abort_if(count($path) >= 5 || in_array($v->recipe_id, $path, true) || ++$visited > 200, 422, 'Subrecetas: ciclo, profundidad mayor a 5 o expansion excesiva.');
            $path[] = $v->recipe_id;
            $v->loadMissing('ingredients', 'components');
            foreach ($v->ingredients as $line) {
                $id = $line->inventory_item_id;
                $quantity = RecipeFraction::multiply(RecipeFraction::decimal($line->base_quantity), $factor);
                $result[$id] ??= ['inventory_item_id' => $id, 'name' => $line->item_name, 'unit' => $line->base_unit, 'fraction' => ['0', '1']];
                $result[$id]['fraction'] = RecipeFraction::add($result[$id]['fraction'], $quantity);
                abort_if(RecipeFraction::compare($result[$id]['fraction'], RecipeFraction::decimal('999999999999999.9999')) > 0, 422, 'El desglose supera el limite de cantidades de inventario.');
            }
            foreach ($v->components as $line) {
                $sub = $cache[$line->subrecipe_version_id] ??= RecipeVersion::findOrFail($line->subrecipe_version_id);
                $root = Recipe::findOrFail($sub->recipe_id);
                abort_unless($root->kind === 'virtual', 422, 'Solo se pueden expandir subrecetas virtuales.');
                $base = in_array($sub->yield_unit, ['g', 'kg'], true) ? 'kg' : (in_array($sub->yield_unit, ['ml', 'l'], true) ? 'l' : 'unit');
                $yield = app(RecipeUnits::class)->convert($sub->yield_quantity, $sub->yield_unit, $base);
                $ratio = RecipeFraction::make(bcmul($line->base_quantity, '10000', 0), bcmul($yield, '10000', 0));
                $walk($sub, RecipeFraction::multiply($factor, $ratio), $path);
            }
        };
        $walk($version, ['1', '1'], []);
        ksort($result);

        return array_values($result);
    }
}
