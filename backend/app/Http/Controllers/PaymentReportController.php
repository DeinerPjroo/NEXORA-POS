<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Reporting\PaymentWorkbook;
use App\Domains\Sales\PaymentBalance;
use App\Domains\Sales\PaymentHistory;
use App\Http\Requests\PaymentHistoryRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class PaymentReportController extends Controller
{
    public function index(PaymentHistoryRequest $request, PaymentHistory $history, PaymentWorkbook $workbook)
    {
        CloudEntitlements::assertModules($request->user()->tenant_id, ['analytics']);
        $data = $request->validated();
        abort_unless(! empty($data['from']) && ! empty($data['to']), 422, 'Indica desde y hasta para exportar.');

        return DB::transaction(function () use ($request, $history, $workbook, $data) {
            $company = $request->user()->tenant()->firstOrFail();
            $timezone = $company->timezone;
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $timezone);
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $timezone);
            abort_unless($from->diffInDays($to) <= 365, 422, 'El reporte admite hasta 366 dias.');
            $q = $history->query($request->user(), $data);
            $preflight = (clone $q)->setEagerLoads([])->withCount('refunds')->limit(2001)->get(['id']);
            abort_if($preflight->count() > 2000 || $preflight->sum('refunds_count') > 50000, 422, 'El filtro supera 2000 pagos o 50000 devoluciones. Reduce el período o los filtros.');
            $payments = $q->limit(2000)->get();
            $summary = $history->summarize($payments);
            $at = now()->toIso8601String();
            $rows = [['Nexora POS · Reporte de pagos'], ['Desde', $data['from'], 'Hasta (inclusive)', $data['to'], 'Zona', $timezone], ['Consultado', $at], ['Fecha del pago; devoluciones acumuladas actuales. Neto no es ganancia ni confirmación bancaria.'], ['Importes como texto decimal exacto; no son fórmulas ni totales de ventas.']];
            $rows[] = ['Empresa', $company->name];
            $rows[] = ['Sucursal solicitada', $data['branch_id'] ?? 'Todas las autorizadas', 'Tipo de metodo', $data['method_kind'] ?? 'Todos'];
            $rows[] = ['Sesion de caja solicitada', $data['cash_session_id'] ?? 'Todas las autorizadas'];
            $rows[] = ['Referencia contiene', $data['reference'] ?? '', 'Revision manual', $data['review_status'] ?? 'Todas'];
            foreach ($summary as $item) {
                $rows[] = ['Resumen del filtro completo', $item['currency'], 'Pagos', $item['count'], 'Aplicado', $item['applied_amount'], 'Devuelto', $item['refunded_amount'], 'Neto', $item['net_paid_amount']];
            }
            $columns = ['Pago', 'Recibo', 'Fecha en zona del reporte', 'Sucursal histórica', 'Método histórico', 'Tipo', 'Procedencia', 'Referencia', 'Moneda', 'Aplicado', 'Devuelto acumulado', 'Neto'];
            $rows[] = $columns;
            $details = [];
            foreach ($payments as $p) {
                $b = app(PaymentBalance::class)->amounts($p);
                $line = [(string) $p->id, 'V-'.str_pad((string) $p->sale->receipt_number, 6, '0', STR_PAD_LEFT), $p->created_at->copy()->setTimezone($timezone)->format('Y-m-d H:i:s P'), $p->sale->branch_name, $p->method_name, $p->method_kind, $p->provenance, $p->reference ?? '', $p->sale->currency, $b['applied_amount'], $b['refunded_amount'], $b['net_paid_amount']];
                $rows[] = $line;
                $details[] = $line;
            }

            return ['company_name' => $company->name, 'columns' => $columns, 'payment_rows' => $details, 'filters' => (object) array_intersect_key($data, array_flip(['branch_id', 'cash_session_id', 'method_kind', 'reference', 'review_status'])), 'count' => $payments->count(), 'summary' => $summary, 'timezone' => $timezone, 'from' => $data['from'], 'to' => $data['to'], 'generated_at' => $at, 'file_name' => 'nexora-pagos-'.$data['from'].'-'.$data['to'].'.xlsx', 'spreadsheet_base64' => $workbook->encode($rows)];
        });
    }
}
