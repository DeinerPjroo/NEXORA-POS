<?php

namespace App\Domains\Reporting;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ProfitabilityPeriodComparison
{
    public function read(User $actor, array $data, IngredientProfitability $service): array
    {
        return DB::transaction(function () use ($actor, $data, $service) {
            $result = $service->read($actor, $data);
            if (! isset($data['compare_from'])) {
                return $result;
            }
            abort_unless(($data['scope'] ?? 'page') === 'filter', 422, 'Comparar requiere el periodo completo.');
            $other = $data;
            unset($other['compare_from'], $other['compare_to'], $other['compare_branch_id']);
            $other = [...$other, 'from' => $data['compare_from'], 'to' => $data['compare_to'], 'branch_id' => $data['compare_branch_id'] ?? $data['branch_id'], 'page' => 1, 'export' => false, 'cost_as_of' => $result['context']['cost_as_of']];
            $baseline = $service->read($actor, $other);
            $delta = [];
            foreach (['net_revenue', 'ingredient_cost', 'ingredient_margin', 'food_cost_percent'] as $field) {
                $a = $result['summary'][$field];
                $b = $baseline['summary'][$field];
                $delta[$field] = $a === null || $b === null ? null : bcsub($a, $b, $field === 'food_cost_percent' ? 2 : 4);
            }
            $result['comparison'] = ['context' => $baseline['context'], 'summary' => $baseline['summary'], 'financial_scope' => $baseline['financial_scope'], 'delta' => $delta, 'basis' => 'Diferencia = periodo principal menos periodo comparado; Food Cost en puntos porcentuales, no crecimiento porcentual. Misma moneda, recetas actuales y fecha de costos comun; costos propios de cada sucursal. Cada periodo conserva sus ventas elegibles y limites. No implica causa, utilidad neta ni costos historicos.'];

            return $result;
        });
    }
}
