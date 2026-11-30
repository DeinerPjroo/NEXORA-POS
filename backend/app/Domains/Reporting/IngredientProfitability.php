<?php

namespace App\Domains\Reporting;

use App\Domains\Inventory\InventoryCosts;
use App\Domains\Inventory\RecipeCosting;
use App\Domains\Inventory\RecipeRequirements;
use App\Domains\Sales\SaleBalance;
use App\Domains\Sales\SaleProductRevenue;
use App\Domains\Sales\SaleTotals;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class IngredientProfitability
{
    public function read(User $actor, array $data): array
    {
        Gate::authorize('recipes.view');
        Gate::authorize('catalog.costs');
        Gate::authorize('sales.view');
        Gate::authorize('orders.view');

        return DB::transaction(function () use ($actor, $data) {
            $branch = Branch::findOrFail($data['branch_id']);
            $company = $actor->tenant()->firstOrFail();
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $company->timezone);
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $company->timezone);
            abort_if($to->lt($from) || $from->diffInDays($to) > 92, 422, 'Elige un periodo de 1 a 93 dias.');
            $costDate = $data['cost_as_of'] ?? CarbonImmutable::now($company->timezone)->toDateString();
            $at = CarbonImmutable::createFromFormat('!Y-m-d', $costDate, $company->timezone)->endOfDay();
            $currency = $data['currency'] ?? $company->currency;
            $sales = Sale::where('branch_id', $branch->id)->where('currency', $currency)->where('status', 'paid')->whereDoesntHave('refunds')->where('created_at', '>=', $from->setTimezone(config('app.timezone')))->where('created_at', '<', $to->addDay()->setTimezone(config('app.timezone')))->with('order.items', 'order.combos', 'payments', 'refunds')->orderByDesc('id')->paginate(20);
            $plans = [];
            $ids = [];
            foreach ($sales as $sale) {
                $balance = app(SaleBalance::class)->amounts($sale);
                if (bccomp($balance['balance_due'], '0', 4) !== 0 || bccomp($balance['refunded_amount'], '0', 4) !== 0) {
                    $plans[$sale->id] = null;

                    continue;
                }
                $plan = app(RecipeRequirements::class)->order($sale->order);
                $plans[$sale->id] = $plan;
                foreach ($plan['ingredients'] as $i) {
                    $ids[$i['inventory_item_id']] = $i['inventory_item_id'];
                }
            }
            $costs = app(InventoryCosts::class)->effective($branch->id, array_values($ids), $at);
            $groups = [];
            $issues = [];
            foreach ($sales as $sale) {
                $plan = $plans[$sale->id];
                if (! $plan) {
                    $issues[] = ['sale_id' => $sale->id, 'reason' => 'La venta no esta saldada sin devoluciones.'];

                    continue;
                }
                $revenue = app(SaleProductRevenue::class)->items($sale);
                $items = $sale->order->items->keyBy('id');
                $combos = $sale->order->combos->keyBy('id');
                $counted = [];
                foreach ($plan['lines'] as $line) {
                    $item = $items->get($line['order_item_id']);
                    $combo = $item->order_combo_id ? $combos->get($item->order_combo_id) : null;
                    $key = ($combo ? 'combo:' : 'regular:').($combo?->product_id ?? $item->product_id).':'.($combo ? 0 : ($item->variant_id ?? 0));
                    $groups[$key] ??= ['product_id' => $combo?->product_id ?? $item->product_id, 'variant_id' => $combo ? null : $item->variant_id, 'name' => $combo?->product_name ?? $item->product_name, 'variant_name' => $combo ? null : $item->variant_name, 'kind' => $combo ? 'combo' : 'regular', 'quantity' => 0, 'sales' => [], 'net_revenue' => '0.0000', 'raw_cost' => '0', 'cost_complete' => true, 'revenue_complete' => true, 'missing_lines' => 0];
                    $g = &$groups[$key];
                    $g['sales'][$sale->id] = true;
                    if (! $combo || ! isset($counted[$combo->id])) {
                        $g['quantity'] += $combo?->quantity ?? $item->quantity;
                        if ($combo) {
                            $counted[$combo->id] = true;
                        }
                    }
                    $income = $revenue['amounts'][$item->id] ?? null;
                    if ($income === null) {
                        $g['revenue_complete'] = false;
                    } else {
                        $g['net_revenue'] = bcadd($g['net_revenue'], $income, 4);
                    }
                    $estimate = app(RecipeCosting::class)->ingredients($line['ingredients'] ?? [], $branch->id, $at, $currency, $line['complete'], $costs);
                    $g['raw_cost'] = bcadd($g['raw_cost'], $estimate['raw_known_cost'], 16);
                    $g['cost_complete'] = $g['cost_complete'] && $estimate['complete'];
                    if (! $estimate['complete']) {
                        $g['missing_lines']++;
                    }
                    unset($g);
                }
            }
            $rows = [];
            $raw = '0';
            $net = '0.0000';
            $complete = $issues === [];
            $incomeComplete = $issues === [];
            $costComplete = $issues === [];
            foreach ($groups as $g) {
                $ready = $g['cost_complete'] && $g['revenue_complete'];
                $complete = $complete && $ready;
                $incomeComplete = $incomeComplete && $g['revenue_complete'];
                $costComplete = $costComplete && $g['cost_complete'];
                $raw = bcadd($raw, $g['raw_cost'], 16);
                $net = bcadd($net, $g['net_revenue'], 4);
                $cost = $g['cost_complete'] ? SaleTotals::round($g['raw_cost']) : null;
                $income = $g['revenue_complete'] ? $g['net_revenue'] : null;
                $rows[] = [...array_intersect_key($g, array_flip(['product_id', 'variant_id', 'name', 'variant_name', 'kind', 'quantity', 'missing_lines'])), 'sales_count' => count($g['sales']), 'complete' => $ready, 'cost_complete' => $g['cost_complete'], 'revenue_complete' => $g['revenue_complete'], 'net_revenue' => $income, 'ingredient_cost' => $cost, 'known_cost' => SaleTotals::round($g['raw_cost']), ...$this->metrics($income, $cost)];
            }
            $sort = $data['sort'] ?? 'margin_desc';
            $field = match ($sort) {
                'cost_desc' => 'ingredient_cost','food_cost_desc' => 'food_cost_percent',default => 'ingredient_margin'
            };
            usort($rows, function ($a, $b) use ($field, $sort) {
                if ($a[$field] === null || $b[$field] === null) {
                    return ($a[$field] === null) <=> ($b[$field] === null);
                }

                return ($sort === 'margin_asc' ? 1 : -1) * bccomp($a[$field], $b[$field], 4) ?: $a['product_id'] <=> $b['product_id'];
            });
            $summary = ['complete' => $complete, 'net_revenue' => $incomeComplete ? $net : null, 'ingredient_cost' => $costComplete ? SaleTotals::round($raw) : null, 'known_cost' => SaleTotals::round($raw), ...$this->metrics($incomeComplete ? $net : null, $costComplete ? SaleTotals::round($raw) : null)];

            return ['data' => $rows, 'meta' => ['current_page' => $sales->currentPage(), 'last_page' => $sales->lastPage(), 'per_page' => $sales->perPage(), 'total' => $sales->total(), 'from' => $sales->firstItem(), 'to' => $sales->lastItem()], 'context' => ['branch_id' => $branch->id, 'currency' => $currency, 'timezone' => $company->timezone, 'from' => $data['from'], 'to' => $data['to'], 'cost_as_of' => $costDate, 'sales_on_page' => $sales->count(), 'scope' => 'page', 'basis' => 'Ventas saldadas sin devoluciones de la pagina. Ingreso neto persistido, sin impuestos, propina ni envio; ingredientes estimados con recetas actuales y costos de la fecha elegida. No es utilidad neta ni costo historico de preparacion.'], 'summary' => $summary, 'issues' => $issues];
        });
    }

    private function metrics(?string $income, ?string $cost): array
    {
        if ($income === null || $cost === null) {
            return ['ingredient_margin' => null, 'food_cost_percent' => null, 'ingredient_margin_percent' => null];
        }
        $food = bccomp($income, '0', 4) > 0 ? bcadd(bcdiv(bcmul($cost, '100', 16), $income, 16), '0.005', 2) : null;

        return ['ingredient_margin' => bcsub($income, $cost, 4), 'food_cost_percent' => $food, 'ingredient_margin_percent' => $food === null ? null : bcsub('100', $food, 2)];
    }
}
