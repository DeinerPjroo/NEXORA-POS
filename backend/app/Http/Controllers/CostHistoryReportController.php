<?php

namespace App\Http\Controllers;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Reporting\PaymentWorkbook;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryItemCost;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CostHistoryReportController extends Controller
{
    public function __invoke(Request $request, PaymentWorkbook $workbook)
    {
        Gate::authorize('recipes.view');
        Gate::authorize('catalog.costs');
        CloudEntitlements::assertModules($request->user()->tenant_id, ['analytics', 'costs']);
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
            'inventory_item_id' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'export' => ['sometimes', 'boolean'],
        ]);

        return DB::transaction(function () use ($request, $data, $workbook) {
            $branch = Branch::findOrFail($data['branch_id']);
            if (isset($data['inventory_item_id'])) {
                InventoryItem::findOrFail($data['inventory_item_id']);
            }
            $company = $request->user()->tenant()->firstOrFail();
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $company->timezone);
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $company->timezone);
            abort_if($from->diffInDays($to) > 365, 422, 'El periodo admite hasta 366 dias.');
            $rows = InventoryItemCost::where('branch_id', $branch->id)
                ->where('created_at', '>=', $from->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'))
                ->where('created_at', '<', $to->addDay()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'))
                ->when($data['inventory_item_id'] ?? null, fn ($q, $id) => $q->where('inventory_item_id', $id))
                ->when($data['search'] ?? null, fn ($q, $term) => $q->whereRaw("item_name LIKE ? ESCAPE '!'", [CatalogSearch::pattern($term)]))
                ->orderByDesc('created_at')->orderByDesc('id')->limit(5001)->get();
            abort_if($rows->count() > 5000, 422, 'El filtro supera 5000 registros; reduce el periodo o filtra por insumo. No se truncan resultados.');
            $rows = $rows->map(fn ($row) => [...$row->only('id', 'inventory_item_id', 'actor_id', 'revision', 'unit_cost', 'currency', 'unit', 'item_name', 'effective_on', 'timezone', 'source', 'reason'), 'registered_at' => CarbonImmutable::parse($row->getRawOriginal('created_at'), config('app.timezone'))->setTimezone($company->timezone)->toIso8601String()]);
            $count = $rows->count();
            $unknown = $rows->whereNull('unit_cost')->count();
            $notes = 'Periodo por fecha real de registro, en zona actual de la empresa; vigencia y zona originales de cada costo se muestran separadas. Nombres de insumos, unidades, moneda, fuente y motivo son los registrados. Revision no equivale a orden de vigencia. Costo desconocido no es cero. Historial manual de referencias de insumos, no costo historico de recetas/preparaciones, valoracion de stock ni gastos. No se suman costos unitarios.';
            if (! ($data['export'] ?? false)) {
                $page = (int) ($data['page'] ?? 1);

                return ['data' => $rows->slice(($page - 1) * 20, 20)->values(), 'meta' => ['current_page' => $page, 'last_page' => max(1, (int) ceil($count / 20)), 'total' => $count, 'per_page' => 20, 'from' => $count && ($page - 1) * 20 < $count ? ($page - 1) * 20 + 1 : null, 'to' => $count && ($page - 1) * 20 < $count ? min($page * 20, $count) : null], 'context' => ['timezone' => $company->timezone, 'branch_name' => $branch->name, 'basis' => $notes], 'counts' => ['total' => $count, 'known' => $count - $unknown, 'unknown' => $unknown]];
            }
            $columns = ['Registro ID', 'Fecha de registro', 'Insumo ID', 'Nombre registrado', 'Revision', 'Moneda', 'Unidad base', 'Costo unitario registrado', 'Vigencia original', 'Zona de vigencia', 'Fuente registrada', 'Motivo registrado', 'Empleado ID'];
            $details = $rows->map(fn ($row) => [(string) $row['id'], $row['registered_at'], (string) $row['inventory_item_id'], $row['item_name'], (string) $row['revision'], $row['currency'], $row['unit'], $row['unit_cost'] ?? 'Desconocido', $row['effective_on'], $row['timezone'], $row['source'], $row['reason'], (string) $row['actor_id']])->all();
            $generated = now()->toIso8601String();
            $sheet = [[$company->name, 'Historial de costos registrados'], ['Sucursal', $branch->name, 'Desde registro', $data['from'], 'Hasta registro inclusive', $data['to'], 'Zona', $company->timezone], ['Generado', $generated], ['Busqueda por nombre registrado', $data['search'] ?? '', 'Insumo ID', $data['inventory_item_id'] ?? 'Todos'], [$notes], $columns, ...$details];

            return ['company_name' => $company->name, 'columns' => $columns, 'activity_rows' => $details, 'count' => $count, 'summary' => [], 'filters' => ['branch_id' => $branch->id, 'search' => $data['search'] ?? ''], 'from' => $data['from'], 'to' => $data['to'], 'timezone' => $company->timezone, 'generated_at' => $generated, 'notes' => $notes.' Sucursal: '.$branch->name.'. Insumo ID: '.($data['inventory_item_id'] ?? 'Todos').'. Busqueda: '.($data['search'] ?? 'Sin filtro'), 'file_name' => 'nexora-historial-costos-'.$data['from'].'-'.$data['to'].'.xlsx', 'spreadsheet_base64' => $workbook->encode($sheet, 'Costos')];
        });
    }
}
