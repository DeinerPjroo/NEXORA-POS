<?php

namespace App\Http\Controllers;

use App\Domains\Reporting\PaymentWorkbook;
use App\Domains\Sales\PaymentOperationsReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class PaymentOperationsReportController extends Controller
{
    private function data(Request $request): array
    {
        return $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'], 'branch_id' => ['sometimes', 'integer', 'min:1'], 'employee_name' => ['sometimes', 'nullable', 'string', 'max:120'], 'device_id' => ['sometimes', 'nullable', 'integer', 'min:1'], 'tenant_id' => ['prohibited']]);
    }

    public function index(Request $request, PaymentOperationsReport $report)
    {
        $data = $this->data($request);

        return DB::transaction(fn () => response()->json(['data' => $report->read($request->user(), $data)])->header('Cache-Control', 'private, no-store'));
    }

    public function export(Request $request, PaymentOperationsReport $report, PaymentWorkbook $workbook)
    {
        Gate::authorize('payments.reports.export');
        $data = $this->data($request);

        return DB::transaction(function () use ($request, $report, $workbook, $data) {
            $result = $report->read($request->user(), $data);
            $rows = [[$result['company_name'].' · Verificaciones y Capture'], ['Desde', $result['from'], 'Hasta', $result['to'], 'Zona', $result['timezone']], ['Consultado', $result['generated_at']], [$result['notes']], ['Sucursal', $data['branch_id'] ?? 'Autorizadas', 'Usuario solicitante (nombre actual)', $data['employee_name'] ?? '', 'Dispositivo', $data['device_id'] ?? 'Todos'], $result['columns'], ...$result['payment_rows']];
            foreach ($result['sections'] as $section) {
                $rows[] = [$section['title']];
                $rows[] = $section['columns'];
                array_push($rows, ...$section['rows']);
            }

            return [...$result, 'file_name' => 'nexora-verificaciones-capture-'.$data['from'].'-'.$data['to'].'.xlsx', 'spreadsheet_base64' => $workbook->encode($rows)];
        });
    }
}
