<?php

namespace App\Http\Controllers;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Reporting\PaymentWorkbook;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryLotReceipt;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class InventoryLotReportController extends Controller
{
    public function __invoke(Request $request, PaymentWorkbook $workbook)
    {
        Gate::authorize('inventory.view');
        CloudEntitlements::assertModules($request->user()->tenant_id, ['analytics', 'inventory']);
        $data = $request->validate(['branch_id' => ['required', 'integer', 'min:1'], 'expected_timezone' => ['required', 'timezone'], 'inventory_item_id' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100'], 'expiry' => ['sometimes', 'in:all,unknown,expired,today,soon,dated'], 'stock' => ['sometimes', 'in:all,positive,zero,unverified'], 'page' => ['sometimes', 'integer', 'min:1'], 'export' => ['sometimes', 'boolean']]);

        return DB::transaction(function () use ($request, $workbook, $data) {
            $branch = Branch::findOrFail($data['branch_id']);
            if (! empty($data['inventory_item_id'])) {
                InventoryItem::findOrFail($data['inventory_item_id']);
            }
            $company = $request->user()->tenant()->firstOrFail();
            abort_unless($company->timezone === $data['expected_timezone'], 409, 'La zona de la empresa cambio. Actualiza el reporte.');
            $receipts = InventoryLotReceipt::where('branch_id', $branch->id)->when($data['inventory_item_id'] ?? null, fn ($q, $id) => $q->where('inventory_item_id', $id))->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereRaw("item_name LIKE ? ESCAPE '!'", [CatalogSearch::pattern($s)])->orWhereRaw("lot_code LIKE ? ESCAPE '!'", [CatalogSearch::pattern($s)])))->with('lotBalance')->latest('id')->limit(20001)->get();
            abort_if($receipts->count() > 20000, 422, 'Mas de 20000 recepciones; filtra insumo/nombre/lote. No se truncan resultados.');
            $now = CarbonImmutable::now();
            $rows = [];
            $summary = [];
            foreach ($receipts as $r) {
                $today = $now->setTimezone($r->timezone)->format('Y-m-d');
                $date = $r->expires_on?->format('Y-m-d');
                $expiry = $date === null ? 'unknown' : ($date < $today ? 'expired' : ($date === $today ? 'today' : ($date <= $now->setTimezone($r->timezone)->addDays(7)->format('Y-m-d') ? 'soon' : 'dated')));
                $assigned = $r->lotBalance?->quantity;
                abort_if($assigned !== null && (bccomp($assigned, '0', 4) < 0 || bccomp($assigned, $r->quantity, 4) > 0), 409, 'Saldo asignado incompatible con la recepcion. El reporte no ajusta stock.');
                $stock = $assigned === null ? 'unverified' : (bccomp($assigned, '0', 4) > 0 ? 'positive' : 'zero');
                if (($data['expiry'] ?? 'all') !== 'all' && $data['expiry'] !== $expiry) {
                    continue;
                }
                if (($data['stock'] ?? 'all') !== 'all' && $data['stock'] !== $stock) {
                    continue;
                }
                $rows[] = ['id' => $r->id, 'inventory_item_id' => $r->inventory_item_id, 'item_name' => $r->item_name, 'unit' => $r->unit, 'lot_code' => $r->lot_code, 'received_quantity' => $r->quantity, 'assigned_quantity' => $assigned, 'lot_revision' => $r->lotBalance?->revision ?? 0, 'expires_on' => $date, 'expiry_status' => $expiry, 'timezone' => $r->timezone, 'created_at' => $r->created_at->toISOString(), 'source_lot_receipt_id' => $r->source_lot_receipt_id, 'inventory_transfer_id' => $r->inventory_transfer_id, 'inventory_movement_id' => $r->inventory_movement_id];
                $summary[$r->unit] ??= ['unit' => $r->unit, 'receipts' => 0, 'unverified' => 0, 'assigned' => '0.0000', 'expired' => '0.0000', 'today' => '0.0000', 'soon' => '0.0000', 'unknown' => '0.0000'];
                $summary[$r->unit]['receipts']++;
                if ($assigned === null) {
                    $summary[$r->unit]['unverified']++;
                } else {
                    $summary[$r->unit]['assigned'] = bcadd($summary[$r->unit]['assigned'], $assigned, 4);
                    if (isset($summary[$r->unit][$expiry])) {
                        $summary[$r->unit][$expiry] = bcadd($summary[$r->unit][$expiry], $assigned, 4);
                    }
                }
            }
            $basis = 'Saldos asignados actuales solo cuando fueron verificados; sin verificar no equivale a cero. Fecha por zona original de cada recepcion; hoy separado de vencido y proximos 7 dias. Cantidad recibida es historica de esa recepcion, tambien en traslados, y no se suma como stock. Saldo positivo no garantiza preparacion: aplican politicas vigentes. Sin valoracion monetaria ni reconstruccion de saldos anteriores.';
            $context = ['branch_name' => $branch->name, 'timezone' => $company->timezone, 'generated_at' => $now->toISOString(), 'basis' => $basis];
            $count = count($rows);
            if (empty($data['export'])) {
                $page = (int) ($data['page'] ?? 1);

                return ['data' => array_slice($rows, ($page - 1) * 20, 20), 'meta' => ['current_page' => $page, 'last_page' => max(1, (int) ceil($count / 20)), 'per_page' => 20, 'total' => $count, 'from' => $count && ($page - 1) * 20 < $count ? ($page - 1) * 20 + 1 : null, 'to' => min($page * 20, $count)], 'summary' => array_values($summary), 'context' => $context];
            }
            $labels = ['unknown' => 'Sin fecha', 'expired' => 'Vencido', 'today' => 'Vence hoy', 'soon' => 'Proximos 7 dias', 'dated' => 'Posterior a 7 dias'];
            $columns = ['Recepcion ID', 'Insumo ID', 'Insumo registrado', 'Unidad', 'Lote', 'Recibido', 'Asignado actual', 'Vence', 'Estado fecha', 'Zona original', 'Fecha recepcion (zona empresa)', 'Recepcion origen ID', 'Traslado ID', 'Movimiento ID'];
            $details = array_map(fn ($r) => [(string) $r['id'], (string) $r['inventory_item_id'], $r['item_name'], $r['unit'], $r['lot_code'], $r['received_quantity'], $r['assigned_quantity'] ?? 'Sin verificar', $r['expires_on'] ?? 'Sin fecha', $labels[$r['expiry_status']], $r['timezone'], CarbonImmutable::parse($r['created_at'])->setTimezone($company->timezone)->format('Y-m-d H:i:s'), $r['source_lot_receipt_id'] ? (string) $r['source_lot_receipt_id'] : 'No aplica', $r['inventory_transfer_id'] ? (string) $r['inventory_transfer_id'] : 'No aplica', (string) $r['inventory_movement_id']], $rows);
            $section = ['title' => 'Saldos actuales del filtro por unidad', 'columns' => ['Unidad', 'Recepciones', 'Sin verificar', 'Asignado', 'Vencido asignado', 'Vence hoy asignado', 'Proximos 7 dias asignado', 'Sin fecha asignado'], 'rows' => array_map(fn ($s) => [$s['unit'], (string) $s['receipts'], (string) $s['unverified'], $s['assigned'], $s['expired'], $s['today'], $s['soon'], $s['unknown']], array_values($summary))];
            $notes = $basis.' Sucursal: '.$branch->name.'; nombre/lote: '.($data['search'] ?? 'Todos').'; estado fecha: '.($data['expiry'] ?? 'all').'; saldo: '.($data['stock'] ?? 'all').'; insumo ID: '.($data['inventory_item_id'] ?? 'Todos').'.';
            $day = $now->setTimezone($company->timezone)->format('Y-m-d');
            $sheet = [[$company->name, 'Lotes y vencimientos'], ['Sucursal', $branch->name, 'Consultado', $context['generated_at']], [$notes], $columns, ...$details, [], [$section['title']], $section['columns'], ...$section['rows']];

            return ['company_name' => $company->name, 'columns' => $columns, 'activity_rows' => $details, 'count' => $count, 'summary' => [], 'sections' => [$section], 'period_label' => 'Recepciones historicas y saldos asignados actuales al consultar.', 'filters' => $data, 'from' => $day, 'to' => $day, 'timezone' => $company->timezone, 'generated_at' => $context['generated_at'], 'notes' => $notes, 'file_name' => 'nexora-lotes-'.$day.'.xlsx', 'spreadsheet_base64' => $workbook->encode($sheet, 'Inventario')];
        });
    }
}
