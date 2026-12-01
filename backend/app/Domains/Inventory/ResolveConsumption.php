<?php

namespace App\Domains\Inventory;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\InventoryConsumptionEntry;
use App\Models\InventoryConsumptionResolution;
use App\Models\InventoryItem;
use App\Models\InventoryLotReceipt;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class ResolveConsumption
{
    public function summary(InventoryConsumptionEntry $entry): array
    {
        $waste = $recovered = '0.0000';
        $revision = 0;
        foreach ($entry->resolutions as $row) {
            $revision = max($revision, $row->revision);
            if ($row->kind === 'waste') {
                $waste = bcadd($waste, $row->quantity, 4);
            } else {
                $recovered = bcadd($recovered, $row->quantity, 4);
            }
        }

        return ['revision' => $revision, 'waste_quantity' => $waste, 'recovered_quantity' => $recovered, 'remaining_quantity' => bcsub(bcsub($entry->quantity, $waste, 4), $recovered, 4)];
    }

    public function execute(User $actor, InventoryConsumptionEntry $entry, array $data): InventoryConsumptionResolution
    {
        foreach (['recipes.view', 'recipes.manage', 'inventory.view', 'inventory.manage'] as $permission) {
            Gate::authorize($permission);
        }
        // Revalidar scope antes de replay y dentro del Tenant lock.
        InventoryConsumptionEntry::findOrFail($entry->id);

        return app(IdempotentOperation::class)->run($actor, 'inventory.consumption.resolve.'.$entry->id, $data, InventoryConsumptionResolution::class, function ($data) use ($actor, $entry) {
            $entry = InventoryConsumptionEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            abort_unless(Branch::findOrFail($entry->branch_id)->is_active, 409, 'La sucursal esta inactiva.');
            $state = $this->summary($entry);
            abort_unless($state['revision'] === (int) $data['revision'] && bccomp($state['remaining_quantity'], $data['expected_remaining'], 4) === 0, 409, 'El consumo cambió. Actualiza su historial.');
            abort_unless(in_array($data['kind'], ['waste', 'recover'], true) && filter_var($data['confirmed_quantity'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma la cantidad física y su destino.');
            abort_unless(bccomp($data['quantity'], '0', 4) > 0 && bccomp($data['quantity'], $state['remaining_quantity'], 4) <= 0, 422, 'La cantidad supera el consumo aún no clasificado.');
            abort_if($entry->unit === 'unit' && bccomp($data['quantity'], bcadd($data['quantity'], '0', 0), 4) !== 0, 422, 'Las unidades no admiten fracciones.');
            $movement = null;
            if ($data['kind'] === 'recover') {
                $event = $entry->lotEvent;
                abort_unless(($entry->stock_pool === 'unassigned' && ! $event) || ($entry->stock_pool === 'fefo' && $event?->purpose === 'usage'), 409, 'No se puede resolver el origen físico del consumo.');
                $receipt = $event ? InventoryLotReceipt::findOrFail($event->inventory_lot_receipt_id) : null;
                $movement = app(InventoryOperations::class)->recoverConsumption($actor, InventoryItem::findOrFail($entry->inventory_item_id), $entry->branch_id, $data['quantity'], $data['reason'], $receipt);
            }
            $row = InventoryConsumptionResolution::create(['branch_id' => $entry->branch_id, 'inventory_item_id' => $entry->inventory_item_id, 'inventory_consumption_id' => $entry->inventory_consumption_id, 'inventory_consumption_entry_id' => $entry->id, 'actor_id' => $actor->id, 'inventory_movement_id' => $movement?->id, 'revision' => $state['revision'] + 1, 'kind' => $data['kind'], 'quantity' => $data['quantity'], 'before_remaining' => $state['remaining_quantity'], 'after_remaining' => bcsub($state['remaining_quantity'], $data['quantity'], 4), 'reason' => $data['reason'], 'confirmed_quantity' => true, 'created_at' => now()]);
            Audit::record('inventory.consumption.resolved', 'Se registró merma o recuperación física de un consumo.', $actor, ['resolution_id' => $row->id, 'entry_id' => $entry->id, 'kind' => $row->kind, 'reason' => $row->reason]);

            return $row;
        });
    }
}
