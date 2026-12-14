<?php

namespace App\Http\Controllers;

use App\Domains\Reporting\PaymentWorkbook;
use App\Domains\Sales\PaymentBalance;
use App\Domains\Sales\PaymentReconciliationContext;
use App\Domains\Sales\PaymentReportData;
use App\Domains\Sales\PaymentReportGroups;
use App\Domains\Sales\PaymentReviewState;
use App\Http\Requests\PaymentHistoryRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class PaymentReportController extends Controller
{
    public function index(PaymentHistoryRequest $request, PaymentWorkbook $workbook)
    {
        Gate::authorize('payments.reports.export');
        $data = $request->validated();

        return DB::transaction(function () use ($request, $workbook, $data) {
            ['company' => $company, 'timezone' => $timezone, 'payments' => $payments, 'summary' => $summary, 'patterns' => $patterns] = app(PaymentReportData::class)->read($request->user(), $data);
            $at = now()->toIso8601String();
            $rows = [['Nexora POS · Reporte de pagos'], ['Desde', $data['from'], 'Hasta (inclusive)', $data['to'], 'Zona', $timezone], ['Consultado', $at], ['Fecha del pago; devoluciones acumuladas actuales. Neto no es ganancia ni confirmación bancaria.'], ['Importes como texto decimal exacto; no son fórmulas ni totales de ventas.']];
            $rows[] = ['Empresa', $company->name];
            $rows[] = ['Sucursal solicitada', $data['branch_id'] ?? 'Todas las autorizadas', 'Tipo de metodo', $data['method_kind'] ?? 'Todos'];
            $rows[] = ['Sesion de caja solicitada', $data['cash_session_id'] ?? 'Todas las autorizadas'];
            $rows[] = ['Metodo contiene', $data['method_name'] ?? '', 'Instrumento historico contiene', $data['instrument_name'] ?? '', 'Usuario (nombre actual) contiene', $data['employee_name'] ?? '', 'Canal', $data['channel'] ?? 'Todos', 'Agrupacion', $data['group_by'] ?? 'Sin agrupar'];
            $rows[] = ['Referencia contiene', $data['reference'] ?? '', 'Revision manual', $data['review_status'] ?? 'Todas'];
            foreach ($summary as $item) {
                $rows[] = ['Resumen del filtro completo', $item['currency'], 'Pagos', $item['count'], 'Aplicado', $item['applied_amount'], 'Devuelto', $item['refunded_amount'], 'Neto', $item['net_paid_amount']];
            }
            $columns = ['Pago', 'Recibo', 'Fecha en zona del reporte', 'Sucursal histórica', 'Método histórico', 'Tipo', 'Procedencia', 'Referencia', 'Moneda', 'Aplicado', 'Devuelto acumulado', 'Neto'];
            $details = [];
            $instrumentRows = [];
            $reviewRows = [];
            foreach ($payments as $p) {
                $b = app(PaymentBalance::class)->amounts($p);
                $line = [(string) $p->id, 'V-'.str_pad((string) $p->sale->receipt_number, 6, '0', STR_PAD_LEFT), $p->created_at->copy()->setTimezone($timezone)->format('Y-m-d H:i:s P'), $p->sale->branch_name, $p->method_name, $p->method_kind, $p->provenance, $p->reference ?? '', $p->sale->currency, $b['applied_amount'], $b['refunded_amount'], $b['net_paid_amount']];
                $details[] = $line;
                $instrument = PaymentReconciliationContext::instrument($p->instrument_snapshot);
                $instrumentRows[] = [(string) $p->id, $instrument === null ? 'No registrado' : trim(($instrument['name'] ?? '').' '.($instrument['identifier_hint'] ?? '').' '.($instrument['device_identifier'] ?? '')), isset($instrument['settlement_receiver']) ? trim(($instrument['settlement_receiver']['name'] ?? '').' '.($instrument['settlement_receiver']['identifier_hint'] ?? '')) : 'No registrada', $p->verification_request_id === null ? 'Registro directo del operador' : 'Verificado administrativamente', $request->user()->hasPermission('payments.evidence.view') ? ($p->evidenceLink ? 'ID '.$p->evidenceLink->evidence_id : 'Sin comprobante') : 'Sin permiso de consulta', $request->user()->hasPermission('team.view') ? (string) $p->actor_id : 'Sin permiso de consulta'];
                $review = $p->latestReview;
                $reviewRows[] = [(string) $p->id, app(PaymentReviewState::class)->status($p), $p->sale->currency, $review?->expected_net_amount ?? 'No registrado', $review?->observed_amount ?? 'No registrado', $review?->difference_amount ?? 'No registrada', $review?->reference ?? '', $review?->actor_name ?? 'No registrado', $review?->created_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i:s P') ?? 'No registrada'];
            }

            $sections = [
                ['title' => 'Instrumentos y comprobantes registrados', 'columns' => ['Pago', 'Instrumento historico', 'Cuenta de liquidacion historica', 'Validacion administrativa', 'Comprobante registrado', 'Usuario del registro (ID)'], 'rows' => $instrumentRows],
                ['title' => 'Ultima revision manual (estado actual)', 'columns' => ['Pago', 'Estado actual', 'Moneda', 'Neto al revisar', 'Observado', 'Diferencia', 'Referencia revisada', 'Responsable de revision', 'Fecha de revision'], 'rows' => $reviewRows],
            ];
            if (! empty($data['group_by'])) {
                $sections[] = app(PaymentReportGroups::class)->section($request->user(), $payments, $data['group_by']);
            }
            $sections[] = $patterns;
            $notes = 'Pagos por fecha de registro; devoluciones acumuladas actuales. Instrumentos historicos, sin datos bancarios completos. La revision conserva los importes observados en su fecha: una revision desactualizada requiere volver a revisar. Registro, verificacion administrativa y conciliacion manual no confirman liquidacion bancaria ni comisiones. Las ventas distintas pueden repetirse entre grupos: no sumarlas como ventas nuevas. Abonos y metodos previos se calculan con pagos anteriores al cobro; sus subconjuntos pueden coincidir y no equivalen al estado actual ni a lotes historicos de pago.';
            $rows[] = [$notes];
            foreach ($sections as $section) {
                $rows[] = [$section['title']];
                $rows[] = $section['columns'];
                array_push($rows, ...$section['rows']);
            }
            $rows[] = $columns;
            array_push($rows, ...$details);

            return ['sections' => $sections, 'notes' => $notes, 'company_name' => $company->name, 'columns' => $columns, 'payment_rows' => $details, 'filters' => (object) array_intersect_key($data, array_flip(['branch_id', 'cash_session_id', 'method_kind', 'reference', 'review_status', 'method_name', 'instrument_name', 'employee_name', 'channel', 'group_by'])), 'count' => $payments->count(), 'summary' => $summary, 'timezone' => $timezone, 'from' => $data['from'], 'to' => $data['to'], 'generated_at' => $at, 'file_name' => 'nexora-pagos-'.$data['from'].'-'.$data['to'].'.xlsx', 'spreadsheet_base64' => $workbook->encode($rows)];
        });
    }
}
