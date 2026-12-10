<?php

namespace App\Domains\Reporting;

use App\Domains\Inventory\InventoryCosts;
use App\Domains\Inventory\RecipeCosting;
use App\Domains\Inventory\RecipeRequirements;
use App\Domains\Sales\SaleBalance;
use App\Domains\Sales\SaleProductRevenue;
use App\Domains\Sales\SaleTotals;
use App\Models\Branch;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleRefund;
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
        if (isset($data['product_id']) || isset($data['category_id'])) {
            Gate::authorize('catalog.view');
        }

        return DB::transaction(function () use ($actor, $data) {
            $branch = Branch::findOrFail($data['branch_id']);
            if (isset($data['product_id'])) {
                Product::findOrFail($data['product_id']);
            }
            if (isset($data['category_id'])) {
                Category::findOrFail($data['category_id']);
            }
            $company = $actor->tenant()->firstOrFail();
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $company->timezone);
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $company->timezone);
            abort_if($to->lt($from) || $from->diffInDays($to) > 92, 422, 'Elige un periodo de 1 a 93 dias.');
            $costDate = $data['cost_as_of'] ?? CarbonImmutable::now($company->timezone)->toDateString();
            $at = CarbonImmutable::createFromFormat('!Y-m-d', $costDate, $company->timezone)->endOfDay();
            $currency = $data['currency'] ?? $company->currency;
            $full = ($data['scope'] ?? 'page') === 'filter';
            abort_if(! $full && (isset($data['product_id']) || isset($data['category_id'])), 422, 'Los filtros de producto/categoria requieren el periodo completo.');
            abort_if(($data['export'] ?? false) && ! $full, 422, 'La exportacion requiere scope=filter; no exporta muestras como periodos completos.');
            $query = Sale::where('branch_id', $branch->id)->where('currency', $currency)->where('created_at', '>=', $from->setTimezone(config('app.timezone')))->where('created_at', '<', $to->addDay()->setTimezone(config('app.timezone')));
            if (isset($data['product_id']) || isset($data['category_id'])) {
                $filter = function ($q, bool $combo) use ($data) {
                    if (isset($data['product_id'])) {
                        $q->where('product_id', (int) $data['product_id']);
                    }
                    if (isset($data['category_id'])) {
                        $path = $combo ? 'snapshot->price_context->catalog_category' : 'price_snapshot->catalog_category';
                        $q->where($path.'->version', 1)->where($path.'->id', (int) $data['category_id']);
                    }
                };
                $query->whereHas('order', fn ($q) => $q->where(fn ($q) => $q->whereHas('items', function ($q) use ($filter) {
                    $q->whereNull('order_combo_id');
                    $filter($q, false);
                })->orWhereHas('combos', fn ($q) => $filter($q, true))));
            }
            $financial = null;
            $exclusions = [];
            if ($full) {
                $all = (clone $query)->orderByDesc('id')->limit(2001)->get();
                abort_if($all->count() > 2000, 422, 'El filtro supera 2000 ventas; reduce el periodo. No se truncan resultados.');
                $ids = $all->modelKeys();
                abort_if(Payment::whereIn('sale_id', $ids)->count() + SaleRefund::whereIn('sale_id', $ids)->count() > 50000, 422, 'El filtro supera 50000 pagos/devoluciones. Reduce el periodo.');
                abort_if(OrderItem::whereIn('order_id', $all->pluck('order_id'))->count() > 20000, 422, 'El filtro supera 20000 lineas de pedidos. Reduce el periodo.');
                $all->load('order.items', 'order.combos', 'payments', 'refunds');
                $financial = ['sales_count' => $all->count(), 'refunded_sales' => 0, 'pending_sales' => 0, 'discount_amount' => '0.0000', 'paid_amount' => '0.0000', 'refunded_amount' => '0.0000', 'net_paid_amount' => '0.0000', 'balance_due' => '0.0000', 'cancelled_balance' => '0.0000'];
                foreach ($all as $sale) {
                    $balance = app(SaleBalance::class)->amounts($sale);
                    foreach (['paid_amount', 'refunded_amount', 'net_paid_amount', 'balance_due', 'cancelled_balance'] as $field) {
                        $financial[$field] = bcadd($financial[$field], $balance[$field], 4);
                    }
                    $financial['discount_amount'] = bcadd($financial['discount_amount'], $sale->discount_amount, 4);
                    $financial['refunded_sales'] += bccomp($balance['refunded_amount'], '0', 4) > 0 ? 1 : 0;
                    $financial['pending_sales'] += bccomp($balance['balance_due'], '0', 4) > 0 ? 1 : 0;
                    $reasons = [];
                    if ($sale->status !== 'paid') {
                        $reasons[] = 'Estado no elegible para margen';
                    }
                    if ($sale->refunds->isNotEmpty()) {
                        $reasons[] = 'Con devoluciones registradas';
                    }
                    if (bccomp($balance['balance_due'], '0', 4) !== 0) {
                        $reasons[] = 'Saldo distinto de cero';
                    }
                    if ($reasons !== []) {
                        $exclusions[] = ['sale_id' => $sale->id, 'order_id' => $sale->order_id, 'status' => $sale->status, 'reason' => implode('; ', $reasons), ...$balance];
                    }
                }
                $sales = $all->filter(fn ($sale) => $sale->status === 'paid' && $sale->refunds->isEmpty());
            } else {
                $sales = $query->where('status', 'paid')->whereDoesntHave('refunds')->with('order.items', 'order.combos', 'payments', 'refunds')->orderByDesc('id')->paginate(20);
            }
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
                    if (isset($data['product_id']) && (int) ($combo?->product_id ?? $item->product_id) !== (int) $data['product_id']) {
                        continue;
                    }
                    if (isset($data['category_id'])) {
                        $category = $combo ? ($combo->snapshot['price_context']['catalog_category'] ?? null) : ($item->price_snapshot['catalog_category'] ?? null);
                        if (! is_array($category) || ($category['version'] ?? null) !== 1 || ($category['id'] ?? null) !== (int) $data['category_id']) {
                            continue;
                        }
                    }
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
            $meta = $full ? ['current_page' => (int) ($data['page'] ?? 1), 'last_page' => max(1, (int) ceil(count($rows) / 20)), 'per_page' => 20, 'total' => count($rows), 'from' => null, 'to' => null] : ['current_page' => $sales->currentPage(), 'last_page' => $sales->lastPage(), 'per_page' => $sales->perPage(), 'total' => $sales->total(), 'from' => $sales->firstItem(), 'to' => $sales->lastItem()];
            if ($full) {
                $start = ($meta['current_page'] - 1) * 20;
                $meta['from'] = $start < count($rows) ? $start + 1 : null;
                $meta['to'] = $start < count($rows) ? min($start + 20, count($rows)) : null;
                if (! ($data['export'] ?? false)) {
                    $rows = array_slice($rows, $start, 20);
                }
                $financial['eligible_sales'] = count(array_filter($plans, fn ($plan) => $plan !== null));
                $financial['excluded_sales'] = $financial['sales_count'] - $financial['eligible_sales'];
            }

            $basis = $full ? 'Margen estimado SOLO de ventas saldadas sin devoluciones del filtro completo; pagina y ranking por producto. Resumen financiero separado de TODAS las ventas registradas en el periodo por fecha de venta, pagos/devoluciones acumulados actuales (no por fecha de movimiento). Descuentos originales ya incluidos en el ingreso neto, no restarlos otra vez. Devoluciones sin asignacion de producto: no se reparten ni se restan del margen de otras ventas. ' : 'Ventas saldadas sin devoluciones de la pagina. ';
            $basis .= 'Filtros producto ID '.($data['product_id'] ?? 'Todos').', categoria registrada ID '.($data['category_id'] ?? 'Todas').'. Categoria por snapshot exacto, sin heredar hijas ni reclasificar ventas antiguas con catalogo actual. Margen: solo lineas coincidentes; cobertura financiera: importes INTEGRALES de ventas que contienen esas lineas, no importes asignados al producto. ';

            return ['data' => $rows, 'meta' => $meta, 'context' => ['company_name' => $company->name, 'branch_id' => $branch->id, 'branch_name' => $branch->name, 'currency' => $currency, 'timezone' => $company->timezone, 'from' => $data['from'], 'to' => $data['to'], 'sort' => $data['sort'] ?? 'margin_desc', 'cost_as_of' => $costDate, 'sales_on_page' => $sales->count(), 'scope' => $full ? 'filter' : 'page', 'basis' => $basis.'Ingreso neto persistido, sin impuestos, propina ni envio; ingredientes estimados con recetas actuales y costos de la fecha elegida. No es utilidad neta ni costo historico de preparacion.'], 'summary' => $summary, 'issues' => $issues, 'financial_scope' => $financial, 'exclusions' => $exclusions];
        });
    }

    private function metrics(?string $income, ?string $cost): array
    {
        return app(IngredientMarginMetrics::class)->calculate($income, $cost);
    }
}
