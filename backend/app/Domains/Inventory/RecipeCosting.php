<?php

namespace App\Domains\Inventory;

use App\Domains\Operations\Money;
use App\Domains\Sales\SaleTotals;
use App\Models\RecipeVersion;
use Carbon\CarbonImmutable;

final class RecipeCosting
{
    public function ingredients(array $ingredients, int $branch, CarbonImmutable $at, string $currency, bool $configurationComplete = true, ?array $resolvedCosts = null): array
    {
        $costs = $resolvedCosts ?? app(InventoryCosts::class)->effective($branch, array_column($ingredients, 'inventory_item_id'), $at);
        $lines = [];
        $known = '0';
        $complete = $configurationComplete;
        foreach ($ingredients as $ingredient) {
            $cost = $costs[$ingredient['inventory_item_id']] ?? null;
            $available = $cost && (int) $cost->branch_id === $branch && $cost->unit_cost !== null && $cost->currency === $currency && $cost->unit === $ingredient['unit'];
            $raw = $available ? bcmul($ingredient['quantity'], $cost->unit_cost, 16) : null;
            if ($raw !== null) {
                $known = bcadd($known, $raw, 16);
            } else {
                $complete = false;
            }
            $lines[] = [...$ingredient, 'cost_id' => $cost?->id, 'cost_revision' => $cost?->revision, 'unit_cost' => $available ? $cost->unit_cost : null, 'cost' => $raw === null ? null : SaleTotals::round($raw), 'cost_status' => $available ? 'known' : ($cost?->currency !== null && $cost->currency !== $currency ? 'currency_mismatch' : 'unknown')];
        }

        return ['complete' => $complete, 'currency' => $currency, 'ingredients' => $lines, 'known_cost' => SaleTotals::round($known), 'total_cost' => $complete ? SaleTotals::round($known) : null, 'raw_known_cost' => $known];
    }

    public function version(RecipeVersion $version, int $branch, CarbonImmutable $at, string $currency): array
    {
        $result = $this->ingredients(app(RecipeExpansion::class)->expand($version), $branch, $at, $currency);
        $raw = $result['raw_known_cost'];
        unset($result['raw_known_cost']);

        return [...$result, 'recipe_version_id' => $version->id, 'recipe_version' => $version->version, 'portions' => $version->portions, 'yield_quantity' => $version->yield_quantity, 'yield_unit' => $version->yield_unit, 'cost_per_portion' => $result['complete'] ? SaleTotals::round(bcdiv($raw, (string) $version->portions, 16)) : null, 'cost_per_yield_unit' => $result['complete'] ? Money::bounded(bcadd(bcdiv($raw, $version->yield_quantity, 16), '0.00005', 4)) : null, 'basis' => 'Costo estimado de ingredientes con vigencias registradas; merma informativa no se suma otra vez. No es valoracion contable ni consumo/costo historico de preparacion.'];
    }

    public function selectedPortion(RecipeVersion $version, int $branch, CarbonImmutable $at, string $currency, array $options): array
    {
        $plan = app(RecipeRequirements::class)->line($version, 1, $options);
        $result = $this->ingredients($plan['ingredients'], $branch, $at, $currency, $plan['complete']);
        unset($result['raw_known_cost']);

        return [...$result, 'selected_option_ids' => $options, 'unmapped_option_ids' => $plan['unmapped_options'], 'basis' => 'Costo estimado de una porcion con las opciones seleccionadas y reglas de esta version. Opciones sin regla implican configuracion incompleta, nunca costo cero. No es precio de venta, validacion comercial del pedido ni costo historico de preparacion.'];
    }
}
