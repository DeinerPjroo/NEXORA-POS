<?php

namespace App\Domains\Reporting;

final class IngredientMarginMetrics
{
    public function calculate(?string $income, ?string $cost): array
    {
        if ($income === null || $cost === null) {
            return ['ingredient_margin' => null, 'food_cost_percent' => null, 'ingredient_margin_percent' => null];
        }
        $food = bccomp($income, '0', 4) > 0 ? bcadd(bcdiv(bcmul($cost, '100', 16), $income, 16), '0.005', 2) : null;

        return ['ingredient_margin' => bcsub($income, $cost, 4), 'food_cost_percent' => $food, 'ingredient_margin_percent' => $food === null ? null : bcsub('100', $food, 2)];
    }
}
