<?php

namespace App\Http\Controllers;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Reporting\PaymentWorkbook;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryLotBalance;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class InventoryReportController extends Controller
{
    public function __invoke(Request $request, PaymentWorkbook $workbook)
    {
        Gate::authorize('inventory.view');
        CloudEntitlements::assertModules($request->user()->tenant_id, ['analytics', 'inventory']);
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'unit' => ['required_with:threshold', 'in:unit,kg,l'],
            'threshold' => ['required_if:state,low', 'string', 'regex:/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,4})?$/D'],
            'state' => ['sometimes', 'in:all,zero,positive,low'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'export' => ['sometimes', 'boolean'],
        ]);
        if (($data['unit'] ?? null) === 'unit' && isset($data['threshold'])) {
            abort_unless(bccomp($data['threshold'], bcadd($data['threshold'], '0', 0), 4) === 0, 422, 'La referencia para unidades debe ser entera.');
        }

        return DB::transaction(function () use ($request, $data, $workbook) {
            $branch = Branch::findOrFail($data['branch_id']);
            $company = $request->user()->tenant()->firstOrFail();
            $items = InventoryItem::when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [CatalogSearch::pattern($s)])->orWhereRaw("code LIKE ? ESCAPE '!'", [CatalogSearch::pattern($s)])))
                ->when($data['unit'] ?? null, fn ($q, $unit) => $q->where('unit', $unit))
                ->with(['balances' => fn ($q) => $q->where('branch_id', $branch->id)])->orderBy('name')->orderBy('id')->limit(5001)->get();
            abort_if($items->count() > 5000, 422, 'El filtro supera 5000 insumos; filtra por nombre/codigo o unidad. No se truncan resultados.');
            $lots = InventoryLotBalance::where('branch_id', $branch->id)->whereIn('inventory_item_id', $items->modelKeys())->limit(20001)->get(['inventory_item_id', 'quantity']);
            abort_if($lots->count() > 20000, 422, 'El filtro supera 20000 saldos de lotes verificados. Reduce el filtro.');
            $assigned = [];
            foreach ($lots as $lot) {
                abort_if(bccomp($lot->quantity, '0', 4) < 0, 409, 'Hay un saldo de lote incompatible; el reporte no ajusta inventario.');
                $assigned[$lot->inventory_item_id] = bcadd($assigned[$lot->inventory_item_id] ?? '0', $lot->quantity, 4);
            }
            $rows = [];
            $summary = [];
            $threshold = isset($data['threshold']) ? bcadd($data['threshold'], '0', 4) : null;
            foreach ($items as $item) {
                $quantity = $item->balances->first()?->quantity ?? '0.0000';
                $allocated = $assigned[$item->id] ?? '0.0000';
                abort_if(bccomp($quantity, '0', 4) < 0 || bccomp($allocated, $quantity, 4) > 0, 409, 'Hay saldos incompatibles con las asignaciones. Revisa el kardex; el reporte no ajusta inventario.');
                $unassigned = bcsub($quantity, $allocated, 4);
                $state = bccomp($quantity, '0', 4) === 0 ? 'zero' : ($threshold !== null && bccomp($quantity, $threshold, 4) <= 0 ? 'low' : 'positive');
                $requested = $data['state'] ?? 'all';
                if (($requested === 'zero' && $state !== 'zero') || ($requested === 'low' && $state !== 'low') || ($requested === 'positive' && bccomp($quantity, '0', 4) <= 0)) {
                    continue;
                }
                $rows[] = [...$item->only('id', 'name', 'code', 'unit'), 'quantity' => $quantity, 'assigned_quantity' => $allocated, 'unassigned_quantity' => $unassigned, 'state' => $state, 'revision' => $item->balances->first()?->revision ?? 0];
                $summary[$item->unit] ??= ['unit' => $item->unit, 'items' => 0, 'zero' => 0, 'low' => $threshold === null ? null : 0, 'quantity' => '0.0000', 'assigned_quantity' => '0.0000', 'unassigned_quantity' => '0.0000'];
                $group = &$summary[$item->unit];
                $group['items']++;
                $group['zero'] += $state === 'zero' ? 1 : 0;
                if ($state === 'low') {
                    $group['low']++;
                }
                $group['quantity'] = bcadd($group['quantity'], $quantity, 4);
                $group['assigned_quantity'] = bcadd($group['assigned_quantity'], $allocated, 4);
                $group['unassigned_quantity'] = bcadd($group['unassigned_quantity'], $unassigned, 4);
                unset($group);
            }
            $notes = 'Existencias fisicas registradas ACTUALES al consultar; no saldo historico al cierre del dia ni disponibilidad de preparacion. Global incluye lotes vencidos/sin fecha; asignado procede solo de saldos de lote verificados, sin asignar no implica lote utilizable. No reserva ni cambia stock. Totales separados por unidad, sin conversiones ni valoracion monetaria. Bajo referencia significa cantidad positiva <= umbral explicito de consulta; cero separado. Sin umbral no se infiere stock bajo ni se guarda politica.';
            $generated = now()->toIso8601String();
            $count = count($rows);
            if (! ($data['export'] ?? false)) {
                $page = (int) ($data['page'] ?? 1);
                $offset = ($page - 1) * 20;

                return ['data' => array_slice($rows, $offset, 20), 'meta' => ['current_page' => $page, 'last_page' => max(1, (int) ceil($count / 20)), 'total' => $count, 'from' => $offset < $count ? $offset + 1 : null, 'to' => $offset < $count ? min($offset + 20, $count) : null], 'summary' => array_values($summary), 'context' => ['branch_name' => $branch->name, 'timezone' => $company->timezone, 'generated_at' => $generated, 'threshold' => $threshold, 'basis' => $notes]];
            }
            $columns = ['Insumo ID', 'Nombre actual', 'Codigo', 'Unidad', 'Cantidad global', 'Asignada a lotes verificados', 'Sin asignar', 'Estado de consulta', 'Revision'];
            $labels = ['zero' => 'Sin existencias', 'low' => 'Bajo referencia', 'positive' => 'Con existencias'];
            $details = array_map(fn ($row) => [(string) $row['id'], $row['name'], $row['code'], $row['unit'], $row['quantity'], $row['assigned_quantity'], $row['unassigned_quantity'], $labels[$row['state']], (string) $row['revision']], $rows);
            $sections = [['title' => 'Totales del filtro completo por unidad', 'columns' => ['Unidad', 'Insumos', 'Sin existencias', 'Bajo referencia', 'Cantidad global', 'Asignada', 'Sin asignar'], 'rows' => array_map(fn ($group) => [$group['unit'], (string) $group['items'], (string) $group['zero'], $group['low'] === null ? 'Sin referencia' : (string) $group['low'], $group['quantity'], $group['assigned_quantity'], $group['unassigned_quantity']], array_values($summary))]];
            $notes .= ' Sucursal: '.$branch->name.'. Nombre/codigo: '.($data['search'] ?? 'Todos').'. Unidad: '.($data['unit'] ?? 'Todas').'. Estado: '.($data['state'] ?? 'all').'. Umbral de consulta: '.($threshold ?? 'Sin referencia').'.';
            $date = CarbonImmutable::now($company->timezone)->toDateString();
            $sheet = [[$company->name, 'Existencias actuales'], ['Sucursal', $branch->name, 'Consultado', $generated, 'Zona', $company->timezone], [$notes], $columns, ...$details, [], [$sections[0]['title']], $sections[0]['columns'], ...$sections[0]['rows']];

            return ['company_name' => $company->name, 'columns' => $columns, 'activity_rows' => $details, 'count' => $count, 'summary' => [], 'sections' => $sections, 'period_label' => 'Existencias actuales al consultar; sin periodo historico.', 'filters' => ['branch_id' => $branch->id, 'search' => $data['search'] ?? ''], 'from' => $date, 'to' => $date, 'timezone' => $company->timezone, 'generated_at' => $generated, 'notes' => $notes, 'file_name' => 'nexora-existencias-'.$date.'.xlsx', 'spreadsheet_base64' => $workbook->encode($sheet, 'Inventario')];
        });
    }
}
