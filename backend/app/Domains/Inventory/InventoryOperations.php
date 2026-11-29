<?php

namespace App\Domains\Inventory;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\InventoryBalance;
use App\Models\InventoryCount;
use App\Models\InventoryItem;
use App\Models\InventoryLotReceipt;
use App\Models\InventoryMovement;
use App\Models\InventoryTransfer;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class InventoryOperations
{
    public function create(User $actor, array $data): InventoryItem
    {
        Gate::authorize('inventory.manage');

        return app(IdempotentOperation::class)->run($actor, 'inventory.item.create', $data, InventoryItem::class, function ($data) use ($actor) {
            abort_if(InventoryItem::where('code', $data['code'])->exists(), 409, 'El codigo ya existe.');
            $item = InventoryItem::create(collect($data)->only(['name', 'code', 'unit'])->all());
            Audit::record('inventory.item.created', 'Se registro un insumo de inventario.', $actor, ['item_id' => $item->id]);

            return $item;
        });
    }

    public function move(User $actor, InventoryItem $item, array $data): InventoryMovement
    {
        Gate::authorize('inventory.manage');
        Branch::findOrFail($data['branch_id']);

        return app(IdempotentOperation::class)->run($actor, 'inventory.move.'.$item->id, $data, InventoryMovement::class, function ($data) use ($actor, $item) {
            return $this->record($actor, $item, $data);
        });
    }

    public function transfer(User $actor, InventoryItem $item, array $data): InventoryTransfer
    {
        Gate::authorize('inventory.manage');
        Branch::findOrFail($data['from_branch_id']);
        Branch::findOrFail($data['to_branch_id']);

        return app(IdempotentOperation::class)->run($actor, 'inventory.transfer.'.$item->id, $data, InventoryTransfer::class, function ($data) use ($actor, $item) {
            Branch::findOrFail($data['from_branch_id']);
            Branch::findOrFail($data['to_branch_id']);
            abort_if((int) $data['from_branch_id'] === (int) $data['to_branch_id'], 422, 'Selecciona sucursales distintas.');
            abort_unless(filter_var($data['confirmed_handover'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma el traslado fisico.');
            $transfer = InventoryTransfer::create(collect($data)->only(['from_branch_id', 'to_branch_id', 'quantity', 'reason'])->all() + ['confirmed_handover' => true, 'inventory_item_id' => $item->id, 'actor_id' => $actor->id, 'created_at' => now()]);
            foreach (['from' => 'out', 'to' => 'in'] as $side => $direction) {
                $this->record($actor, $item, ['branch_id' => $data[$side.'_branch_id'], 'revision' => $data[$side.'_revision'], 'expected_quantity' => $data[$side.'_quantity'], 'quantity' => $data['quantity'], 'direction' => $direction, 'reason' => $data['reason']], $transfer->id);
            }
            Audit::record('inventory.transfer.recorded', 'Se registro un traslado fisico completado entre sucursales.', $actor, ['transfer_id' => $transfer->id, 'reason' => $data['reason']]);

            return $transfer;
        });
    }

    public function receiveLot(User $actor, InventoryItem $item, array $data): InventoryLotReceipt
    {
        Gate::authorize('inventory.manage');
        Branch::findOrFail($data['branch_id']);

        return app(IdempotentOperation::class)->run($actor, 'inventory.lot.receive.'.$item->id, $data, InventoryLotReceipt::class, function ($data) use ($actor, $item) {
            $timezone = $actor->tenant()->value('timezone');
            abort_unless($timezone === $data['expected_timezone'], 409, 'La zona horaria cambio. Actualiza antes de registrar.');
            abort_unless(filter_var($data['confirmed_received'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma la recepcion fisica.');
            $movement = $this->record($actor, $item, [...$data, 'direction' => 'in']);
            $receipt = InventoryLotReceipt::create(['branch_id' => $movement->branch_id, 'inventory_item_id' => $movement->inventory_item_id, 'inventory_movement_id' => $movement->id, 'actor_id' => $actor->id, 'lot_code' => $data['lot_code'], 'expires_on' => $data['expires_on'], 'timezone' => $timezone, 'quantity' => $movement->quantity, 'item_name' => $movement->item_name, 'unit' => $movement->unit, 'reason' => $data['reason'], 'confirmed_received' => true, 'created_at' => now()]);
            Audit::record('inventory.lot.received', 'Se registro una entrada fisica con lote y fecha declarados.', $actor, ['receipt_id' => $receipt->id, 'movement_id' => $movement->id, 'reason' => $data['reason']]);

            return $receipt;
        });
    }

    public function count(User $actor, InventoryItem $item, array $data): InventoryCount
    {
        Gate::authorize('inventory.manage');
        Branch::findOrFail($data['branch_id']);

        return app(IdempotentOperation::class)->run($actor, 'inventory.count.'.$item->id, $data, InventoryCount::class, function ($data) use ($actor, $item) {
            $branch = Branch::findOrFail($data['branch_id']);
            abort_unless($branch->is_active, 409, 'La sucursal esta inactiva.');
            $item = InventoryItem::findOrFail($item->id);
            $balance = InventoryBalance::where('branch_id', $branch->id)->where('inventory_item_id', $item->id)->lockForUpdate()->first();
            $before = $balance?->quantity ?? '0.0000';
            $revision = $balance?->revision ?? 0;
            abort_unless($revision === (int) $data['revision'] && bccomp($before, $data['expected_quantity'], 4) === 0, 409, 'Las existencias cambiaron. Vuelve a consultar antes de confirmar el conteo.');
            abort_unless(filter_var($data['confirmed_count'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma el conteo fisico.');
            abort_if($item->unit === 'unit' && bccomp($data['counted_quantity'], bcadd($data['counted_quantity'], '0', 0), 4) !== 0, 422, 'Las unidades se cuentan sin fracciones.');
            $difference = bcsub($data['counted_quantity'], $before, 4);
            $count = InventoryCount::create(['branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'actor_id' => $actor->id, 'before_quantity' => $before, 'counted_quantity' => $data['counted_quantity'], 'difference' => $difference, 'balance_revision' => $revision, 'item_name' => $item->name, 'unit' => $item->unit, 'confirmed_count' => true, 'reason' => $data['reason'], 'created_at' => now()]);
            if (bccomp($difference, '0', 4) !== 0) {
                $this->record($actor, $item, ['branch_id' => $branch->id, 'revision' => $revision, 'expected_quantity' => $before, 'quantity' => ltrim($difference, '-'), 'direction' => bccomp($difference, '0', 4) > 0 ? 'in' : 'out', 'reason' => $data['reason']], null, $count->id);
            } else {
                $balance ??= new InventoryBalance(['branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'quantity' => '0', 'revision' => 0]);
                $balance->revision++;
                $balance->save();
            }
            Audit::record('inventory.count.recorded', 'Se registro un conteo fisico y su diferencia calculada.', $actor, ['count_id' => $count->id, 'difference' => $difference, 'reason' => $data['reason']]);

            return $count;
        });
    }

    private function record(User $actor, InventoryItem $item, array $data, ?int $transferId = null, ?int $countId = null): InventoryMovement
    {
        $branch = Branch::findOrFail($data['branch_id']);
        abort_unless($branch->is_active, 409, 'La sucursal esta inactiva.');
        $item = InventoryItem::findOrFail($item->id);
        $balance = InventoryBalance::where('branch_id', $branch->id)->where('inventory_item_id', $item->id)->lockForUpdate()->first();
        $before = $balance?->quantity ?? '0.0000';
        abort_unless(($balance?->revision ?? 0) === (int) $data['revision'] && bccomp($before, $data['expected_quantity'], 4) === 0, 409, 'Las existencias cambiaron. Actualiza antes de registrar.');
        abort_unless(bccomp($data['quantity'], '0', 4) > 0, 422, 'La cantidad debe ser positiva.');
        abort_if($item->unit === 'unit' && bccomp($data['quantity'], bcadd($data['quantity'], '0', 0), 4) !== 0, 422, 'Las unidades se registran sin fracciones.');
        $after = $data['direction'] === 'in' ? bcadd($before, $data['quantity'], 4) : bcsub($before, $data['quantity'], 4);
        abort_unless(bccomp($after, '0', 4) >= 0 && bccomp($after, '999999999999999.9999', 4) <= 0, 422, 'Existencias insuficientes o cantidad fuera de rango.');
        $balance ??= new InventoryBalance(['branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'revision' => 0]);
        $balance->quantity = $after;
        $balance->revision++;
        $balance->save();
        $movement = InventoryMovement::create(['inventory_count_id' => $countId, 'inventory_transfer_id' => $transferId, 'branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'actor_id' => $actor->id, 'direction' => $data['direction'], 'quantity' => $data['quantity'], 'before_quantity' => $before, 'after_quantity' => $after, 'item_name' => $item->name, 'unit' => $item->unit, 'reason' => $data['reason'], 'created_at' => now()]);
        Audit::record('inventory.movement.recorded', 'Se registro un movimiento manual de existencias.', $actor, ['movement_id' => $movement->id, 'reason' => $data['reason']]);

        return $movement;
    }
}
