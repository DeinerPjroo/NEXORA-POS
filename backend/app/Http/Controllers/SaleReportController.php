<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Reporting\PaymentWorkbook;
use App\Domains\Reporting\SaleReportScope;
use App\Domains\Sales\SaleBalance;
use App\Http\Requests\SaleReportRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SaleReportController extends Controller
{
    public function index(SaleReportRequest $request, PaymentWorkbook $workbook)
    {
        CloudEntitlements::assertModules($request->user()->tenant_id, ['analytics']);

        return DB::transaction(function () use ($request, $workbook) {
            $data = $request->validated();
            [$company, $q] = app(SaleReportScope::class)->build($request->user(), $data);
            $discountsOnly = (bool) ($data['discounts_only'] ?? false);
            if ($discountsOnly) {
                $q->where('discount_amount', '>', '0');
            }
            $check = (clone $q)->withCount('payments', 'refunds')->limit(2001)->get(['id']);
            abort_if($check->count() > 2000 || $check->sum('payments_count') + $check->sum('refunds_count') > 50000, 422, 'El filtro supera 2000 ventas o 50000 movimientos. Reduce el período o los filtros.');
            $sales = $q->with(['order:id,tenant_id,branch_id,channel', 'payments:id,tenant_id,sale_id,amount', 'refunds:id,tenant_id,sale_id,amount'])->orderByDesc('created_at')->orderByDesc('id')->limit(2000)->get();
            $byEmployee = ($data['group_by'] ?? null) === 'employee';
            // Users have no tenant global scope: constrain the lookup explicitly.
            $names = $byEmployee ? User::where('tenant_id', $request->user()->tenant_id)->whereIn('id', $sales->pluck('created_by')->unique())->pluck('name', 'id') : collect();
            $employees = [];
            $summary = [];
            $details = [];
            $fields = ['subtotal', 'discount_amount', 'tax_amount', 'tip_amount', 'delivery_fee_total', 'total'];
            $columns = ['Recibo', 'Fecha de venta', 'Sucursal histórica', 'Canal', 'Estado actual', 'Moneda', 'Total original', 'Pagado acumulado', 'Devuelto acumulado', 'Neto cobrado', 'Saldo pendiente', 'Saldo cancelado', 'Total ajustado actual'];
            $notes = 'Período por fecha de venta; pagos, devoluciones y estados acumulados actuales. Neto no es ganancia ni confirmación bancaria. Subtotal/impuestos son snapshots: no sumar componentes para recalcular el total, especialmente con impuestos incluidos.';
            foreach ($sales as $sale) {
                $balance = app(SaleBalance::class)->amounts($sale);
                $summary[$sale->currency] ??= ['currency' => $sale->currency, 'count' => 0, ...array_fill_keys([...$fields, ...array_keys($balance)], '0.0000')];
                $employeeKey = $sale->currency.':'.$sale->created_by;
                if ($byEmployee) {
                    $employees[$employeeKey] ??= ['employee_id' => (string) $sale->created_by, 'name' => $names->get($sale->created_by, 'Nombre no disponible'), 'currency' => $sale->currency, 'count' => 0, ...array_fill_keys([...$fields, ...array_keys($balance)], '0.0000')];
                    $employees[$employeeKey]['count']++;
                }
                $amounts = [...array_combine($fields, array_map(fn ($f) => $sale->$f, $fields)), ...$balance];
                foreach ($amounts as $key => $amount) {
                    $summary[$sale->currency][$key] = bcadd($summary[$sale->currency][$key], $amount, 4);
                    if ($byEmployee) {
                        $employees[$employeeKey][$key] = bcadd($employees[$employeeKey][$key], $amount, 4);
                    }
                }
                $summary[$sale->currency]['count']++;
                $details[] = ['V-'.str_pad((string) $sale->receipt_number, 6, '0', STR_PAD_LEFT), $sale->created_at->copy()->setTimezone($company->timezone)->format('Y-m-d H:i:s P'), $sale->branch_name, $sale->order?->channel ?? 'Sin canal', $sale->status, $sale->currency, $sale->total, $balance['paid_amount'], $balance['refunded_amount'], $balance['net_paid_amount'], $balance['balance_due'], $balance['cancelled_balance'], $balance['effective_total']];
            }
            if ($byEmployee) {
                $columns = ['Empleado ID', 'Nombre actual', 'Moneda', 'Ventas', 'Total original', 'Pagado acumulado', 'Devuelto acumulado', 'Neto cobrado', 'Saldo pendiente', 'Saldo cancelado', 'Total ajustado actual'];
                $details = array_map(fn ($g) => [$g['employee_id'], $g['name'], $g['currency'], (string) $g['count'], ...array_map(fn ($k) => $g[$k], ['total', 'paid_amount', 'refunded_amount', 'net_paid_amount', 'balance_due', 'cancelled_balance', 'effective_total'])], array_values($employees));
                $notes .= ' Agrupado por empleado que registro la venta (sale.created_by), no por mesero, creador del pedido ni autor de abonos posteriores. Nombres actuales, identidad historica por ID; incluye empleados desactivados. No representa comisiones, asistencia ni rendimiento laboral.';
            }
            if ($discountsOnly) {
                $columns[] = 'Descuento de venta registrado';
                if (! $byEmployee) {
                    $columns[] = 'Motivo del descuento';
                }
                foreach ($details as $index => &$line) {
                    $line[] = $byEmployee ? array_values($employees)[$index]['discount_amount'] : $sales[$index]->discount_amount;
                    if (! $byEmployee) {
                        $line[] = $sales[$index]->discount_reason ?? 'Sin motivo registrado';
                    }
                }
                unset($line);
                $notes .= ' Solo ventas con discount_amount positivo. Descuento de venta persistido; no suma rebajas ya incluidas en precios de catalogo/promociones ni descuenta otra vez devoluciones.';
            }
            $summary = array_values($summary);
            $at = now()->toIso8601String();
            $rows = [[$company->name.' · Reporte de ventas'], ['Desde', $data['from'], 'Hasta (inclusive)', $data['to'], 'Zona', $company->timezone], ['Consultado', $at], ['Sucursal solicitada', $data['branch_id'] ?? 'Todas las autorizadas', 'Canal', $data['channel'] ?? 'Todos'], [$notes], ['Importes como texto decimal exacto; las ventas devueltas conservan sus totales originales.']];
            $labels = ['count' => 'Ventas', 'subtotal' => 'Subtotal original', 'discount_amount' => 'Descuentos', 'tax_amount' => 'Impuestos persistidos', 'tip_amount' => 'Propinas', 'delivery_fee_total' => 'Domicilios', 'total' => 'Total original', 'paid_amount' => 'Pagado acumulado', 'refunded_amount' => 'Devuelto acumulado', 'net_paid_amount' => 'Neto cobrado', 'balance_due' => 'Pendiente', 'cancelled_balance' => 'Saldo cancelado', 'effective_total' => 'Total ajustado actual'];
            foreach ($summary as $group) {
                foreach ($group as $key => $value) {
                    if ($key !== 'currency') {
                        $rows[] = ['Resumen del filtro completo', $group['currency'], $labels[$key], $value];
                    }
                }
            }
            $rows[] = $columns;
            foreach ($details as $line) {
                $rows[] = $line;
            }

            return ['company_name' => $company->name, 'count' => $sales->count(), 'summary' => $summary, 'columns' => $columns, 'sale_rows' => $details, 'filters' => (object) array_intersect_key($data, array_flip(['branch_id', 'channel', 'group_by', 'discounts_only'])), 'from' => $data['from'], 'to' => $data['to'], 'timezone' => $company->timezone, 'generated_at' => $at, 'notes' => $notes, 'file_name' => ($discountsOnly ? 'nexora-descuentos-' : ($byEmployee ? 'nexora-ventas-empleados-' : 'nexora-ventas-')).$data['from'].'-'.$data['to'].'.xlsx', 'spreadsheet_base64' => $workbook->encode($rows, 'Ventas')];
        });
    }
}
