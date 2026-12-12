<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Reporting\PaymentWorkbook;
use App\Domains\Reporting\SaleReportScope;
use App\Domains\Sales\SaleBalance;
use App\Domains\Sales\SaleProductRevenue;
use App\Http\Requests\SaleReportRequest;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

final class ProductSoldReportController extends Controller
{
    public function index(SaleReportRequest $request, PaymentWorkbook $workbook, SaleReportScope $scope)
    {
        CloudEntitlements::assertModules($request->user()->tenant_id, ['analytics']);

        return DB::transaction(function () use ($request, $workbook, $scope) {
            $data = $request->validated();
            $byCategory = ($data['group_by'] ?? null) === 'category';
            [$company,$q] = $scope->build($request->user(), $data);
            $check = (clone $q)->withCount('payments', 'refunds')->limit(2001)->get(['id', 'order_id']);
            abort_if($check->count() > 2000 || $check->sum('payments_count') + $check->sum('refunds_count') > 50000, 422, 'Reduce el filtro: máximo 2000 ventas y 50000 movimientos.');
            $orders = Order::whereIn('id', $check->pluck('order_id'))->withCount('items', 'combos')->get(['id']);
            abort_if($orders->sum('items_count') + $orders->sum('combos_count') > 20000, 422, 'Reduce el filtro: máximo 20000 líneas y cabeceras.');
            $sales = $q->with(['order:id,tenant_id,branch_id', 'order.items:id,tenant_id,order_id,order_combo_id,product_id,variant_id,product_name,variant_name,sku,quantity,line_subtotal,price_snapshot', 'order.combos:id,tenant_id,order_id,product_id,product_name,sku,quantity,snapshot', 'payments:id,tenant_id,sale_id,amount', 'refunds:id,tenant_id,sale_id,amount'])->orderBy('id')->limit(2000)->get();
            $groups = [];
            $summary = [];
            $returns = [];
            foreach ($sales as $sale) {
                abort_unless($sale->order && $sale->order->items->isNotEmpty(), 422, 'Una venta no conserva líneas históricas suficientes.');
                $plan = app(SaleProductRevenue::class)->items($sale);
                $balance = app(SaleBalance::class)->amounts($sale);
                $currency = $sale->currency;
                $summary[$currency] ??= ['currency' => $currency, 'product_net_amount' => '0.0000', 'paid_amount' => '0.0000', 'refunded_amount' => '0.0000', 'net_paid_amount' => '0.0000', 'balance_due' => '0.0000'];
                foreach (['paid_amount', 'refunded_amount', 'net_paid_amount', 'balance_due'] as $key) {
                    $summary[$currency][$key] = bcadd($summary[$currency][$key], $balance[$key], 4);
                }
                if (! $plan['complete']) {
                    $summary[$currency]['product_net_amount'] = null;
                }
                if (bccomp($balance['refunded_amount'], '0', 4) > 0 || $sale->status === 'refunded') {
                    $returns[] = ['V-'.str_pad((string) $sale->receipt_number, 6, '0', STR_PAD_LEFT), $currency, $balance['paid_amount'], $balance['refunded_amount'], $balance['net_paid_amount'], $balance['balance_due'], $sale->status];
                }
                $combos = $sale->order->combos->keyBy('id');
                $counted = [];
                foreach ($sale->order->items->sortBy('id') as $item) {
                    $combo = $item->order_combo_id ? $combos->get($item->order_combo_id) : null;
                    abort_if($item->order_combo_id && ! $combo, 422, 'Falta la cabecera histórica de un combo.');
                    $identity = [$currency, $combo ? 'Combo' : 'Producto', $combo?->product_id ?? $item->product_id, $combo ? null : $item->variant_id, $combo?->product_name ?? $item->product_name, $combo ? '' : ($item->variant_name ?? ''), $combo ? $combo->sku : $item->sku];
                    if ($byCategory) {
                        $snapshot = $combo ? ($combo->snapshot['price_context']['catalog_category'] ?? null) : ($item->price_snapshot['catalog_category'] ?? null);
                        $known = is_array($snapshot) && ($snapshot['version'] ?? null) === 1 && is_int($snapshot['id'] ?? null) && is_string($snapshot['name'] ?? null);
                        // No joins to current categories: historical gaps remain explicit.
                        $identity = [$currency, 'Categoria', $known ? $snapshot['id'] : null, null, $known ? $snapshot['name'] : 'Sin categoria historica registrada', '', ''];
                    }
                    $key = json_encode($identity, JSON_THROW_ON_ERROR);
                    $groups[$key] ??= ['identity' => $identity, 'quantity' => '0', 'sales' => [], 'amount' => '0.0000'];
                    $g = &$groups[$key];
                    $g['sales'][$sale->id] = true;
                    if (! $combo || ! isset($counted[$combo->id])) {
                        $g['quantity'] = bcadd($g['quantity'], (string) ($combo?->quantity ?? $item->quantity), 0);
                        if ($combo) {
                            $counted[$combo->id] = true;
                        }
                    }
                    $amount = $plan['complete'] ? ($plan['amounts'][$item->id] ?? null) : null;
                    if ($amount === null) {
                        $g['amount'] = null;
                        $summary[$currency]['product_net_amount'] = null;
                    } else {
                        if ($g['amount'] !== null) {
                            $g['amount'] = bcadd($g['amount'], $amount, 4);
                        }
                        if ($summary[$currency]['product_net_amount'] !== null) {
                            $summary[$currency]['product_net_amount'] = bcadd($summary[$currency]['product_net_amount'], $amount, 4);
                        }
                    }
                    unset($g);
                }
            }
            $columns = ['Producto histórico', 'Variante histórica', 'SKU histórico', 'Tipo', 'Moneda', 'Cantidad original', 'Ventas distintas', 'Base original sin impuestos', 'Integridad'];
            $details = [];
            foreach ($groups as $g) {
                $id = $g['identity'];
                $details[] = [$id[4], $id[5], $id[6] ?? '', $id[1], $id[0], $g['quantity'], (string) count($g['sales']), $g['amount'] ?? 'No disponible', $g['amount'] === null ? 'Datos insuficientes' : 'Completa'];
            }
            if ($byCategory) {
                $columns = ['Categoria historica', 'Categoria ID', 'Moneda', 'Unidades originales (combos una vez)', 'Ventas distintas', 'Base original sin impuestos', 'Integridad'];
                $details = [];
                foreach ($groups as $g) {
                    $id = $g['identity'];
                    $details[] = [$id[4], $id[2] === null ? 'No registrado' : (string) $id[2], $id[0], $g['quantity'], (string) count($g['sales']), $g['amount'] ?? 'No disponible', $g['amount'] === null ? 'Datos insuficientes' : 'Completa'];
                }
            }
            usort($details, fn ($a, $b) => strcmp(implode('|', array_slice($a, 0, 5)), implode('|', array_slice($b, 0, 5))));
            $returnColumns = ['Recibo', 'Moneda', 'Pagado acumulado', 'Devuelto acumulado', 'Neto cobrado', 'Saldo pendiente', 'Estado actual'];
            $notes = 'Cantidades originales vendidas por producto/variante, antes de devoluciones. Base original tras descuentos, sin impuestos, propina ni envío; no es ganancia ni cobro. Combos por cabecera: sus componentes aportan base sin duplicar unidades. Devoluciones monetarias por venta, SIN asignación a productos ni cantidades devueltas. Pagos/devoluciones/saldos del resumen son acumulados de las ventas del período, no por producto. Nombres históricos separados cuando cambian. No disponible significa información insuficiente, nunca cero.';
            if ($byCategory) {
                $notes .= ' Categoria registrada al agregar la linea al pedido, no la clasificacion actual. Sin categoria historica registrada agrupa lineas anteriores sin snapshot, sin reconstruir historia. Combos usan categoria de su cabecera; ventas distintas por categoria no se suman como total de ventas.';
            }
            $at = now()->toIso8601String();
            $summary = array_values($summary);
            $rows = [[$company->name.' · Productos vendidos'], ['Desde', $data['from'], 'Hasta', $data['to'], 'Zona', $company->timezone], ['Consultado', $at], ['Sucursal', $data['branch_id'] ?? 'Todas las autorizadas', 'Canal', $data['channel'] ?? 'Todos'], [$notes]];
            $labels = ['product_net_amount' => 'Base original de productos', 'paid_amount' => 'Pagado de ventas', 'refunded_amount' => 'Devuelto de ventas sin asignar', 'net_paid_amount' => 'Neto cobrado de ventas', 'balance_due' => 'Pendiente de ventas'];
            foreach ($summary as $group) {
                foreach ($labels as $key => $label) {
                    $rows[] = ['Resumen', $group['currency'], $label, $group[$key] ?? 'No disponible'];
                }
            }
            $rows[] = $columns;
            foreach ($details as $line) {
                $rows[] = $line;
            }$rows[] = ['Devoluciones monetarias de ventas: no restar a cantidades ni bases por producto'];
            $rows[] = $returnColumns;
            foreach ($returns as $line) {
                $rows[] = $line;
            }

            return ['company_name' => $company->name, 'count' => count($details), 'sales_count' => $sales->count(), 'summary' => $summary, 'columns' => $columns, 'product_rows' => $details, 'refund_columns' => $returnColumns, 'refund_rows' => $returns, 'filters' => (object) array_intersect_key($data, array_flip(['branch_id', 'channel', 'group_by'])), 'from' => $data['from'], 'to' => $data['to'], 'timezone' => $company->timezone, 'generated_at' => $at, 'notes' => $notes, 'file_name' => ($byCategory ? 'nexora-categorias-' : 'nexora-productos-').$data['from'].'-'.$data['to'].'.xlsx', 'spreadsheet_base64' => $workbook->encode($rows, 'Productos')];
        });
    }
}
