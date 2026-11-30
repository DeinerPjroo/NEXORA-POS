<?php

namespace App\Domains\Inventory;

use Illuminate\Validation\ValidationException;

final class RecipeUnits
{
    public function convert(string $quantity, string $unit, string $base): string
    {
        $units = ['unit' => ['unit', '1'], 'kg' => ['kg', '1'], 'g' => ['kg', '0.001'], 'l' => ['l', '1'], 'ml' => ['l', '0.001']];
        if (! isset($units[$unit]) || $units[$unit][0] !== $base) {
            throw ValidationException::withMessages(['ingredients' => 'La unidad no corresponde a la dimension del insumo.']);
        }
        $exact = bcmul($quantity, $units[$unit][1], 7);
        $rounded = bcadd($exact, '0', 4);
        if (bccomp($exact, $rounded, 7) !== 0 || bccomp($rounded, '0', 4) <= 0) {
            throw ValidationException::withMessages(['ingredients' => 'La cantidad debe representar al menos 0.0001 de la unidad base, sin perder precision.']);
        }

        return $rounded;
    }
}
