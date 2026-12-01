<?php

namespace App\Domains\Inventory;

use App\Models\Branch;
use App\Models\InventoryConsumptionEntry;
use App\Models\InventoryConsumptionResolution;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ConsumptionReport
{
    public function read(User $actor, array $data): array
    {
        Gate::authorize('recipes.view');
        Gate::authorize('inventory.view');

        return DB::transaction(function () use ($actor, $data) {
            $branch = Branch::findOrFail($data['branch_id']);
            $company = $actor->tenant()->firstOrFail();
            abort_unless($company->timezone === $data['expected_timezone'], 409, 'La zona de la empresa cambió. Actualiza el reporte.');
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $company->timezone);
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $company->timezone);
            abort_unless($from <= $to && $from->diffInDays($to) < 93, 422, 'Selecciona un período de hasta 93 días.');
            $start = $from->setTimezone(config('app.timezone'));
            $end = $to->addDay()->setTimezone(config('app.timezone'));
            $entries = InventoryConsumptionEntry::where('branch_id', $branch->id)->whereHas('consumption', fn ($q) => $q->where('created_at', '>=', $start)->where('created_at', '<', $end));
            $resolutions = InventoryConsumptionResolution::where('branch_id', $branch->id)->where('created_at', '>=', $start)->where('created_at', '<', $end)->with('entry');
            abort_if((clone $entries)->count() > 20000 || (clone $resolutions)->count() > 20000, 422, 'El período supera 20000 entradas o clasificaciones. Reduce el intervalo.');
            $rows = [];
            foreach ($entries->lazyById(500) as $entry) {
                $this->add($rows, $entry, 'consumed_quantity', $entry->quantity);
            }
            foreach ($resolutions->lazyById(500) as $resolution) {
                abort_unless(in_array($resolution->kind, ['waste', 'recover'], true), 409, 'Clasificación de consumo no reconocida.');
                $this->add($rows, $resolution->entry, $resolution->kind === 'waste' ? 'waste_quantity' : 'recovered_quantity', $resolution->quantity);
            }
            $rows = array_values($rows);
            usort($rows, fn ($a, $b) => strcmp($a['unit'], $b['unit']) ?: bccomp($b['consumed_quantity'], $a['consumed_quantity'], 4) ?: ($a['inventory_item_id'] <=> $b['inventory_item_id']));
            $summary = [];
            $ranks = [];
            foreach ($rows as &$row) {
                $unit = $row['unit'];
                $row['rank_in_unit'] = $ranks[$unit] = ($ranks[$unit] ?? 0) + 1;
                $row['net_outflow_quantity'] = bcsub($row['consumed_quantity'], $row['recovered_quantity'], 4);
                $summary[$unit] ??= ['unit' => $unit, 'consumed_quantity' => '0.0000', 'waste_quantity' => '0.0000', 'recovered_quantity' => '0.0000', 'net_outflow_quantity' => '0.0000'];
                foreach (['consumed_quantity', 'waste_quantity', 'recovered_quantity', 'net_outflow_quantity'] as $field) {
                    $summary[$unit][$field] = bcadd($summary[$unit][$field], $row[$field], 4);
                }
            }
            unset($row);

            return ['rows' => $rows, 'summary' => array_values($summary), 'context' => ['branch_id' => $branch->id, 'from' => $data['from'], 'to' => $data['to'], 'timezone' => $company->timezone, 'checked_at' => now()->toISOString(), 'basis' => 'Cada evento se cuenta en su propia fecha. Merma identifica ingredientes ya descontados y no se resta otra vez. Salida neta = consumo − recuperación; puede ser negativa por devoluciones de consumos anteriores. Ranking por cantidad consumida dentro de cada unidad. Totales de todo el período, no solo de la página. Nombres conservados del primer evento consultado; sin costos ni utilidad financiera.']];
        });
    }

    private function add(array &$rows, InventoryConsumptionEntry $entry, string $field, string $quantity): void
    {
        $id = $entry->inventory_item_id;
        $rows[$id] ??= ['inventory_item_id' => $id, 'name' => $entry->item_name, 'unit' => $entry->unit, 'consumed_quantity' => '0.0000', 'waste_quantity' => '0.0000', 'recovered_quantity' => '0.0000'];
        $rows[$id][$field] = bcadd($rows[$id][$field], $quantity, 4);
    }
}
