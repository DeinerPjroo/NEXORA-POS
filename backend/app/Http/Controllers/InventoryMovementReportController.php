<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Reporting\PaymentWorkbook;
use App\Models\Branch;
use App\Models\InventoryConsumptionEntry;
use App\Models\InventoryConsumptionResolution;
use App\Models\InventoryCount;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\PurchaseReceiptLine;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class InventoryMovementReportController extends Controller
{
    public function __invoke(Request $request, PaymentWorkbook $workbook)
    {
        Gate::authorize('inventory.view');
        CloudEntitlements::assertModules($request->user()->tenant_id, ['analytics', 'inventory']);
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d'],
            'expected_timezone' => ['required', 'timezone'],
            'search' => ['nullable', 'string', 'max:100'],
            'inventory_item_id' => ['nullable', 'integer', 'min:1'],
            'actor_id' => ['nullable', 'integer', 'min:1'],
            'kind' => ['sometimes', 'in:all,in,out,manual,purchase,transfer,count,consumption,recovery,waste'],
            'page' => ['sometimes', 'integer', 'min:1'], 'export' => ['sometimes', 'boolean'],
        ]);

        return DB::transaction(function () use ($request, $data, $workbook) {
            $branch = Branch::findOrFail($data['branch_id']);
            if (! empty($data['inventory_item_id'])) {
                InventoryItem::findOrFail($data['inventory_item_id']);
            }
            $company = $request->user()->tenant()->firstOrFail();
            abort_unless($company->timezone === $data['expected_timezone'], 409, 'La zona de la empresa cambio. Actualiza el reporte.');
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $company->timezone);
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $company->timezone);
            abort_unless($from <= $to && $from->diffInDays($to) < 93, 422, 'Selecciona hasta 93 dias.');
            $start = $from->setTimezone(config('app.timezone'));
            $end = $to->addDay()->setTimezone(config('app.timezone'));
            $filter = function ($q) use ($branch, $start, $end, $data) {
                return $q->where('branch_id', $branch->id)->where('created_at', '>=', $start)->where('created_at', '<', $end)
                    ->when($data['inventory_item_id'] ?? null, fn ($q, $id) => $q->where('inventory_item_id', $id))
                    ->when($data['actor_id'] ?? null, fn ($q, $id) => $q->where('actor_id', $id));
            };
            $movements = $filter(InventoryMovement::query())->with('lotEvent', 'lotReceipt')->orderBy('id')->limit(20001)->get();
            $counts = $filter(InventoryCount::query())->where('difference', '0')->orderBy('id')->limit(20001)->get();
            $waste = $filter(InventoryConsumptionResolution::query())->where('kind', 'waste')->with('entry')->orderBy('id')->limit(20001)->get();
            abort_if($movements->count() + $counts->count() + $waste->count() > 20000, 422, 'El periodo supera 20000 eventos. Reduce el periodo o filtra insumo/usuario; no se truncan datos.');
            $ids = $movements->modelKeys();
            $entries = InventoryConsumptionEntry::where('branch_id', $branch->id)->whereIn('inventory_movement_id', $ids)->get(['id', 'inventory_movement_id', 'order_id', 'inventory_consumption_id'])->keyBy('inventory_movement_id');
            $recoveries = InventoryConsumptionResolution::where('branch_id', $branch->id)->whereIn('inventory_movement_id', $ids)->get(['id', 'inventory_movement_id', 'inventory_consumption_entry_id'])->keyBy('inventory_movement_id');
            $purchases = PurchaseReceiptLine::where('branch_id', $branch->id)->whereIn('inventory_movement_id', $ids)->get(['id', 'inventory_movement_id', 'purchase_order_id', 'purchase_receipt_id'])->keyBy('inventory_movement_id');
            $rows = [];
            foreach ($movements as $m) {
                $kind = $m->inventory_transfer_id ? 'transfer' : ($m->inventory_count_id ? 'count' : (in_array($m->origin, ['kitchen', 'fulfillment'], true) ? 'consumption' : $m->origin));
                $refs = ['Movimiento #'.$m->id];
                if ($m->inventory_transfer_id) {
                    $refs[] = 'Traslado #'.$m->inventory_transfer_id;
                }
                if ($m->inventory_count_id) {
                    $refs[] = 'Conteo #'.$m->inventory_count_id;
                }
                if ($entry = $entries->get($m->id)) {
                    $refs[] = 'Consumo #'.$entry->inventory_consumption_id.' / entrada #'.$entry->id.' / pedido #'.$entry->order_id;
                }
                if ($recovery = $recoveries->get($m->id)) {
                    $refs[] = 'Recuperacion #'.$recovery->id.' / entrada #'.$recovery->inventory_consumption_entry_id;
                }
                if ($purchase = $purchases->get($m->id)) {
                    $refs[] = 'Compra #'.$purchase->purchase_order_id.' / recepcion #'.$purchase->purchase_receipt_id;
                }
                $lot = $m->lotEvent?->inventory_lot_receipt_id ?? $m->lotReceipt?->id;
                if ($lot) {
                    $refs[] = 'Recepcion de lote #'.$lot;
                }
                $rows[] = ['key' => 'm'.$m->id, 'date' => $m->created_at, 'item_id' => $m->inventory_item_id, 'name' => $m->item_name, 'unit' => $m->unit, 'kind' => $kind, 'direction' => $m->direction, 'quantity' => $m->quantity, 'before' => $m->before_quantity, 'after' => $m->after_quantity, 'actor_id' => $m->actor_id, 'reason' => $m->reason, 'reference' => implode('; ', $refs)];
            }
            foreach ($counts as $c) {
                $rows[] = ['key' => 'c'.$c->id, 'date' => $c->created_at, 'item_id' => $c->inventory_item_id, 'name' => $c->item_name, 'unit' => $c->unit, 'kind' => 'count', 'direction' => null, 'quantity' => '0.0000', 'before' => $c->before_quantity, 'after' => $c->counted_quantity, 'actor_id' => $c->actor_id, 'reason' => $c->reason, 'reference' => 'Conteo #'.$c->id.' sin diferencia; sin movimiento'.($c->inventory_lot_receipt_id ? '; recepcion de lote #'.$c->inventory_lot_receipt_id : '')];
            }
            foreach ($waste as $w) {
                $rows[] = ['key' => 'w'.$w->id, 'date' => $w->created_at, 'item_id' => $w->inventory_item_id, 'name' => $w->entry->item_name, 'unit' => $w->entry->unit, 'kind' => 'waste', 'direction' => null, 'quantity' => $w->quantity, 'before' => null, 'after' => null, 'actor_id' => $w->actor_id, 'reason' => $w->reason, 'reference' => 'Merma #'.$w->id.' / entrada consumida #'.$w->inventory_consumption_entry_id.'; clasificacion sin nueva salida'];
            }
            $kind = $data['kind'] ?? 'all';
            $search = mb_strtolower(trim($data['search'] ?? ''));
            $rows = array_values(array_filter($rows, fn ($row) => ($search === '' || str_contains(mb_strtolower($row['name']), $search)) && ($kind === 'all' || (in_array($kind, ['in', 'out'], true) ? $row['direction'] === $kind : $row['kind'] === $kind))));
            usort($rows, fn ($a, $b) => $b['date'] <=> $a['date'] ?: strcmp($a['key'], $b['key']));
            $actors = User::where('tenant_id', $company->id)->whereIn('id', array_unique(array_column($rows, 'actor_id')))->get(['id', 'name'])->keyBy('id');
            $totals = [];
            $labels = ['manual' => 'Manual', 'purchase' => 'Recepcion de compra', 'transfer' => 'Traslado', 'count' => 'Conteo / ajuste', 'consumption' => 'Consumo', 'recovery' => 'Recuperacion', 'waste' => 'Merma clasificada'];
            $details = [];
            foreach ($rows as $row) {
                $unit = $row['unit'];
                $totals[$unit] ??= ['unit' => $unit, 'events' => 0, 'in' => '0.0000', 'out' => '0.0000', 'waste' => '0.0000'];
                $totals[$unit]['events']++;
                $field = $row['direction'] ?? ($row['kind'] === 'waste' ? 'waste' : null);
                if ($field) {
                    $totals[$unit][$field] = bcadd($totals[$unit][$field], $row['quantity'], 4);
                }
                $actor = 'Usuario #'.$row['actor_id'].($actors->has($row['actor_id']) ? ' / '.$actors[$row['actor_id']]->name.' (nombre actual)' : '');
                $details[] = [$row['date']->setTimezone($company->timezone)->format('Y-m-d H:i:s'), (string) $row['item_id'], $row['name'], $unit, $labels[$row['kind']] ?? $row['kind'], $row['direction'] === 'in' ? 'Entrada' : ($row['direction'] === 'out' ? 'Salida' : 'Sin movimiento'), $row['quantity'], $row['before'] ?? 'No aplica', $row['after'] ?? 'No aplica', $actor, $row['reason'], $row['reference']];
            }
            $columns = ['Fecha y hora', 'Insumo ID', 'Insumo registrado', 'Unidad', 'Tipo', 'Direccion', 'Cantidad', 'Antes global', 'Despues global', 'Responsable', 'Motivo', 'Origen'];
            $summaryColumns = ['Unidad', 'Eventos', 'Entradas', 'Salidas', 'Neto entradas - salidas', 'Merma clasificada (sin segunda salida)'];
            $summaryRows = array_map(fn ($r) => [$r['unit'], (string) $r['events'], $r['in'], $r['out'], bcsub($r['in'], $r['out'], 4), $r['waste']], array_values($totals));
            $basis = 'Eventos por su fecha real en la sucursal autorizada. Antes/despues son snapshots globales del movimiento, no saldos de cierre ni saldos de lote. Conteos sin diferencia no crean movimientos. Merma clasifica consumo anterior sin descontarlo otra vez; recuperaciones figuran una sola vez como entradas. Totales separados por unidad, sin valuacion. Nombre del responsable actual; identidad historica por ID.';
            $count = count($details);
            $generated = now()->toISOString();
            $context = ['branch_name' => $branch->name, 'timezone' => $company->timezone, 'generated_at' => $generated, 'basis' => $basis];
            if (empty($data['export'])) {
                $page = (int) ($data['page'] ?? 1);

                return ['columns' => $columns, 'data' => array_slice($details, ($page - 1) * 20, 20), 'meta' => ['current_page' => $page, 'last_page' => max(1, (int) ceil($count / 20)), 'per_page' => 20, 'total' => $count, 'from' => $count && ($page - 1) * 20 < $count ? ($page - 1) * 20 + 1 : null, 'to' => min($page * 20, $count)], 'summary_columns' => $summaryColumns, 'summary_rows' => $summaryRows, 'context' => $context];
            }
            $notes = $basis.' Sucursal: '.$branch->name.'; tipo: '.$kind.'; nombre: '.($data['search'] ?? 'Todos').'; insumo ID: '.($data['inventory_item_id'] ?? 'Todos').'; usuario ID: '.($data['actor_id'] ?? 'Todos').'.';
            $section = ['title' => 'Totales del filtro completo por unidad', 'columns' => $summaryColumns, 'rows' => $summaryRows];
            $sheet = [[$company->name, 'Movimientos y kardex'], ['Sucursal', $branch->name, 'Desde', $data['from'], 'Hasta', $data['to'], 'Zona', $company->timezone], [$notes], $columns, ...$details, [], [$section['title']], $summaryColumns, ...$summaryRows];

            return ['company_name' => $company->name, 'columns' => $columns, 'activity_rows' => $details, 'count' => $count, 'summary' => [], 'sections' => [$section], 'filters' => $data, 'from' => $data['from'], 'to' => $data['to'], 'timezone' => $company->timezone, 'generated_at' => $generated, 'notes' => $notes, 'file_name' => 'nexora-kardex-'.$data['from'].'.xlsx', 'spreadsheet_base64' => $workbook->encode($sheet, 'Inventario')];
        });
    }
}
