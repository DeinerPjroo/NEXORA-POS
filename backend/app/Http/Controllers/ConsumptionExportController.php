<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Inventory\ConsumptionReport;
use App\Domains\Reporting\PaymentWorkbook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ConsumptionExportController extends Controller
{
    public function index(Request $request, ConsumptionReport $service, PaymentWorkbook $workbook)
    {
        CloudEntitlements::assertModules($request->user()->tenant_id, ['analytics', 'inventory']);

        return DB::transaction(function () use ($request, $service, $workbook) {
            $data = $request->validate(['tenant_id' => ['prohibited'], 'branch_id' => ['required', 'integer', 'min:1'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d'], 'expected_timezone' => ['required', 'string', 'max:64']]);
            $report = $service->read($request->user(), $data);
            abort_if(count($report['rows']) > 5000, 422, 'El filtro supera 5000 insumos. Reduce el período; la exportación no se trunca.');
            $company = $request->user()->tenant()->firstOrFail();
            $columns = ['Insumo histórico', 'Unidad', 'Puesto en unidad', 'Consumo', 'Merma identificada', 'Recuperado', 'Salida neta'];
            $details = array_map(fn ($row) => [$row['name'], $row['unit'], (string) $row['rank_in_unit'], $row['consumed_quantity'], $row['waste_quantity'], $row['recovered_quantity'], $row['net_outflow_quantity']], $report['rows']);
            $notes = $report['context']['basis'];
            $rows = [[$company->name.' · Consumos reales'], ['Desde', $data['from'], 'Hasta (inclusive)', $data['to'], 'Zona', $report['context']['timezone']], ['Sucursal', $data['branch_id'], 'Consultado', $report['context']['checked_at']], [$notes], ['Unidades separadas; cantidades decimales exactas como texto. Sin costos ni valores financieros.']];
            $metrics = ['consumed_quantity' => 'Consumo', 'waste_quantity' => 'Merma identificada', 'recovered_quantity' => 'Recuperado', 'net_outflow_quantity' => 'Salida neta'];
            foreach ($report['summary'] as $summary) {
                foreach ($metrics as $key => $label) {
                    $rows[] = ['Totales del período', $summary['unit'], $label, $summary[$key]];
                }
            }
            $rows[] = $columns;
            foreach ($details as $row) {
                $rows[] = $row;
            }

            return ['company_name' => $company->name, 'count' => count($details), 'summary' => $report['summary'], 'columns' => $columns, 'consumption_rows' => $details, 'filters' => (object) ['branch_id' => $data['branch_id']], 'from' => $data['from'], 'to' => $data['to'], 'timezone' => $report['context']['timezone'], 'generated_at' => $report['context']['checked_at'], 'notes' => $notes, 'file_name' => 'nexora-consumos-'.$data['from'].'-'.$data['to'].'.xlsx', 'spreadsheet_base64' => $workbook->encode($rows, 'Consumos')];
        });
    }
}
