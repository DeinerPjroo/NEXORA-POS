<?php

namespace App\Domains\Inventory;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\InventoryBalance;
use App\Models\InventoryCount;
use App\Models\InventoryItem;
use App\Models\InventoryLotBalance;
use App\Models\InventoryLotEvent;
use App\Models\InventoryLotReceipt;
use App\Models\InventoryMovement;
use App\Models\InventoryTransfer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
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

    public function transfer(User $actor, InventoryItem $item, array $data, ?InventoryLotReceipt $sourceReceipt = null): InventoryTransfer
    {
        Gate::authorize('inventory.manage');
        Branch::findOrFail($data['from_branch_id']);
        Branch::findOrFail($data['to_branch_id']);
        if ($sourceReceipt !== null) {
            $data['source_lot_receipt_id'] = $sourceReceipt->id;
        } else {
            unset($data['source_lot_receipt_id']);
        }

        return app(IdempotentOperation::class)->run($actor, 'inventory.transfer.'.$item->id, $data, InventoryTransfer::class, function ($data) use ($actor, $item) {
            Branch::findOrFail($data['from_branch_id']);
            Branch::findOrFail($data['to_branch_id']);
            abort_if((int) $data['from_branch_id'] === (int) $data['to_branch_id'], 422, 'Selecciona sucursales distintas.');
            abort_unless(filter_var($data['confirmed_handover'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma el traslado fisico.');
            $receipt = null;
            $lot = null;
            $lotBefore = null;
            if (isset($data['source_lot_receipt_id'])) {
                $receipt = InventoryLotReceipt::whereKey($data['source_lot_receipt_id'])->where('branch_id', $data['from_branch_id'])->where('inventory_item_id', $item->id)->firstOrFail();
                $lot = InventoryLotBalance::where('inventory_lot_receipt_id', $receipt->id)->lockForUpdate()->firstOrFail();
                abort_unless($lot->revision === (int) $data['lot_revision'] && bccomp($lot->quantity, $data['expected_lot_quantity'], 4) === 0, 409, 'El saldo del lote cambio. Actualiza la consulta.');
                abort_unless(bccomp($data['quantity'], '0', 4) > 0 && bccomp($data['quantity'], $lot->quantity, 4) <= 0, 422, 'Cantidad superior al saldo asignado del lote.');
                $lotBefore = $lot->quantity;
                $lot->quantity = bcsub($lotBefore, $data['quantity'], 4);
                $lot->revision++;
                $lot->save();
            }
            $transfer = InventoryTransfer::create(collect($data)->only(['from_branch_id', 'to_branch_id', 'quantity', 'reason'])->all() + ['source_lot_receipt_id' => $receipt?->id, 'confirmed_handover' => true, 'inventory_item_id' => $item->id, 'actor_id' => $actor->id, 'created_at' => now()]);
            $movements = [];
            foreach (['from' => 'out', 'to' => 'in'] as $side => $direction) {
                $movements[$side] = $this->record($actor, $item, ['branch_id' => $data[$side.'_branch_id'], 'revision' => $data[$side.'_revision'], 'expected_quantity' => $data[$side.'_quantity'], 'quantity' => $data['quantity'], 'direction' => $direction, 'reason' => $data['reason']], $transfer->id);
            }
            if ($receipt) {
                $in = $movements['to'];
                $destination = InventoryLotReceipt::create(['branch_id' => $in->branch_id, 'inventory_item_id' => $item->id, 'inventory_movement_id' => $in->id, 'source_lot_receipt_id' => $receipt->id, 'inventory_transfer_id' => $transfer->id, 'actor_id' => $actor->id, 'lot_code' => $receipt->lot_code, 'expires_on' => $receipt->expires_on?->format('Y-m-d'), 'timezone' => $receipt->timezone, 'quantity' => $in->quantity, 'item_name' => $in->item_name, 'unit' => $in->unit, 'reason' => $data['reason'], 'confirmed_received' => true, 'created_at' => now()]);
                InventoryLotBalance::create(['branch_id' => $in->branch_id, 'inventory_item_id' => $item->id, 'inventory_lot_receipt_id' => $destination->id, 'quantity' => $in->quantity, 'revision' => 1]);
                foreach (['from', 'to'] as $side) {
                    $before = $side === 'from' ? $lotBefore : '0.0000';
                    $after = $side === 'from' ? $lot->quantity : $in->quantity;
                    InventoryLotEvent::create(['branch_id' => $data[$side.'_branch_id'], 'inventory_item_id' => $item->id, 'inventory_lot_receipt_id' => $side === 'from' ? $receipt->id : $destination->id, 'actor_id' => $actor->id, 'inventory_movement_id' => $movements[$side]->id, 'kind' => $side === 'from' ? 'transfer_out' : 'transfer_in', 'purpose' => null, 'before_quantity' => $before, 'after_quantity' => $after, 'difference' => bcsub($after, $before, 4), 'balance_revision' => $data[$side.'_revision'], 'confirmed_quantity' => true, 'reason' => $data['reason'], 'created_at' => now()]);
                }
                Audit::record('inventory.lot.transferred', 'Se traslado stock asignado conservando lote, fecha y zona.', $actor, ['transfer_id' => $transfer->id, 'source_receipt_id' => $receipt->id, 'destination_receipt_id' => $destination->id]);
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

            return $this->recordLot($actor, $movement, $data, $timezone);

        });
    }

    private function recordLot(User $actor, InventoryMovement $movement, array $data, string $timezone): InventoryLotReceipt
    {
        $receipt = InventoryLotReceipt::create(['branch_id' => $movement->branch_id, 'inventory_item_id' => $movement->inventory_item_id, 'inventory_movement_id' => $movement->id, 'actor_id' => $actor->id, 'lot_code' => $data['lot_code'], 'expires_on' => $data['expires_on'], 'timezone' => $timezone, 'quantity' => $movement->quantity, 'item_name' => $movement->item_name, 'unit' => $movement->unit, 'reason' => $data['reason'], 'confirmed_received' => true, 'created_at' => now()]);
        Audit::record('inventory.lot.received', 'Se registro una entrada fisica con lote y fecha declarados.', $actor, ['receipt_id' => $receipt->id, 'movement_id' => $movement->id, 'reason' => $data['reason']]);

        return $receipt;
    }

    // El movimiento proviene del kernel en la misma recepcion: nunca registrar otra entrada.
    public function attachPurchaseLot(User $actor, InventoryMovement $movement, array $lot, string $expectedTimezone, string $reason): InventoryLotReceipt
    {
        Gate::authorize('purchases.receive');
        Gate::authorize('inventory.manage');
        abort_unless(DB::transactionLevel() > 0, 500, 'El lote exige transaccion de recepcion.');
        $movement = InventoryMovement::findOrFail($movement->id);
        abort_unless($movement->origin === 'purchase' && $movement->direction === 'in', 409, 'El lote no corresponde a una entrada de compra.');
        $timezone = $actor->tenant()->firstOrFail()->timezone;
        abort_unless($timezone === $expectedTimezone, 409, 'La zona de registro cambio. Actualiza la recepcion.');
        abort_if(InventoryLotReceipt::where('inventory_movement_id', $movement->id)->exists(), 409, 'El ingreso ya tiene un lote vinculado.');
        $receipt = $this->recordLot($actor, $movement, ['lot_code' => $lot['code'], 'expires_on' => $lot['expires_on'] ?? null, 'reason' => $reason], $timezone);
        if (filter_var($lot['assign_verified'], FILTER_VALIDATE_BOOLEAN)) {
            $balance = InventoryBalance::where('branch_id', $movement->branch_id)->where('inventory_item_id', $movement->inventory_item_id)->lockForUpdate()->firstOrFail();
            $free = bcsub($balance->quantity, InventoryLotBalance::total($movement->branch_id, $movement->inventory_item_id), 4);
            abort_if(bccomp($movement->quantity, $free, 4) > 0, 422, 'No hay stock sin asignar suficiente para verificar el lote.');
            $revision = $balance->revision;
            InventoryLotBalance::create(['branch_id' => $movement->branch_id, 'inventory_item_id' => $movement->inventory_item_id, 'inventory_lot_receipt_id' => $receipt->id, 'quantity' => $movement->quantity, 'revision' => 1]);
            $balance->revision++;
            $balance->save();
            $event = InventoryLotEvent::create(['branch_id' => $movement->branch_id, 'inventory_item_id' => $movement->inventory_item_id, 'inventory_lot_receipt_id' => $receipt->id, 'actor_id' => $actor->id, 'inventory_movement_id' => null, 'kind' => 'allocate', 'purpose' => null, 'before_quantity' => '0', 'after_quantity' => $movement->quantity, 'difference' => $movement->quantity, 'balance_revision' => $revision, 'confirmed_quantity' => true, 'reason' => $reason, 'created_at' => now()]);
            Audit::record('inventory.lot.stock_recorded', 'Se verifico la asignacion fisica del lote recibido en compra.', $actor, ['event_id' => $event->id, 'receipt_id' => $receipt->id, 'reason' => $reason]);
        }

        return $receipt;
    }

    public function lotStock(User $actor, InventoryLotReceipt $receipt, array $data, bool $withdraw = false): InventoryLotEvent
    {
        Gate::authorize('inventory.manage');
        Branch::findOrFail($receipt->branch_id);

        return app(IdempotentOperation::class)->run($actor, 'inventory.lot.'.($withdraw ? 'withdraw.' : 'allocate.').$receipt->id, $data, InventoryLotEvent::class, function ($data) use ($actor, $receipt, $withdraw) {
            $receipt = InventoryLotReceipt::findOrFail($receipt->id);
            $branch = Branch::findOrFail($receipt->branch_id);
            abort_unless($branch->is_active, 409, 'La sucursal esta inactiva.');
            $balance = InventoryBalance::where('branch_id', $branch->id)->where('inventory_item_id', $receipt->inventory_item_id)->lockForUpdate()->firstOrFail();
            $lot = InventoryLotBalance::where('inventory_lot_receipt_id', $receipt->id)->lockForUpdate()->first();
            $before = $lot?->quantity ?? '0.0000';
            $lotRevision = $lot?->revision ?? 0;
            abort_unless($balance->revision === (int) $data['revision'] && bccomp($balance->quantity, $data['expected_quantity'], 4) === 0 && $lotRevision === (int) $data['lot_revision'] && bccomp($before, $data['expected_lot_quantity'], 4) === 0, 409, 'Los saldos cambiaron. Actualiza la consulta de lotes.');
            abort_unless(filter_var($data['confirmed_quantity'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma la cantidad fisica.');
            $item = InventoryItem::findOrFail($receipt->inventory_item_id);
            abort_if($item->unit === 'unit' && bccomp($data['quantity'], bcadd($data['quantity'], '0', 0), 4) !== 0, 422, 'Las unidades no admiten fracciones.');
            if ($withdraw) {
                abort_unless($lot && bccomp($data['quantity'], '0', 4) > 0 && bccomp($data['quantity'], $before, 4) <= 0, 422, 'Cantidad superior al saldo asignado del lote.');
                abort_unless(in_array($data['purpose'], ['usage', 'discard'], true), 422, 'Indica el tipo de salida.');
                abort_if($data['purpose'] === 'usage' && $receipt->expires_on && $receipt->expires_on->format('Y-m-d') < CarbonImmutable::today($receipt->timezone)->format('Y-m-d'), 422, 'Fecha vencida: registra una baja explicita, no una salida para uso.');
                $after = bcsub($before, $data['quantity'], 4);
            } else {
                $after = bcadd($data['quantity'], '0', 4);
                abort_if(bccomp($after, $receipt->quantity, 4) > 0, 422, 'La asignacion no puede superar lo recibido en esta recepcion.');
                $tracked = InventoryLotBalance::total($branch->id, $item->id);
                abort_if(bccomp(bcadd(bcsub($tracked, $before, 4), $after, 4), $balance->quantity, 4) > 0, 422, 'No hay suficiente existencia sin asignar.');
            }
            $revision = $balance->revision;
            $lot ??= new InventoryLotBalance(['branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'inventory_lot_receipt_id' => $receipt->id, 'revision' => 0]);
            $lot->quantity = $after;
            $lot->revision++;
            $lot->save();
            $movement = null;
            if ($withdraw) {
                $movement = $this->record($actor, $item, ['branch_id' => $branch->id, 'revision' => $revision, 'expected_quantity' => $balance->quantity, 'quantity' => $data['quantity'], 'direction' => 'out', 'reason' => $data['reason']]);
            } else {
                $balance->revision++;
                $balance->save();
            }
            $event = InventoryLotEvent::create(['branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'inventory_lot_receipt_id' => $receipt->id, 'actor_id' => $actor->id, 'inventory_movement_id' => $movement?->id, 'kind' => $withdraw ? 'withdraw' : 'allocate', 'purpose' => $withdraw ? $data['purpose'] : null, 'before_quantity' => $before, 'after_quantity' => $after, 'difference' => bcsub($after, $before, 4), 'balance_revision' => $revision, 'confirmed_quantity' => true, 'reason' => $data['reason'], 'created_at' => now()]);
            Audit::record('inventory.lot.stock_recorded', 'Se registro una asignacion o salida explicita de lote.', $actor, ['event_id' => $event->id, 'receipt_id' => $receipt->id, 'reason' => $data['reason']]);

            return $event;
        });
    }

    public function count(User $actor, InventoryItem $item, array $data, ?InventoryLotReceipt $lotReceipt = null): InventoryCount
    {
        Gate::authorize('inventory.manage');
        Branch::findOrFail($data['branch_id']);

        if ($lotReceipt) {
            $data['count_lot_receipt_id'] = $lotReceipt->id;
        } else {
            unset($data['count_lot_receipt_id']);
        }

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
            $receipt = null;
            $lot = null;
            $lotBefore = null;
            $lotCounted = null;
            if (isset($data['count_lot_receipt_id'])) {
                $receipt = InventoryLotReceipt::whereKey($data['count_lot_receipt_id'])->where('branch_id', $branch->id)->where('inventory_item_id', $item->id)->firstOrFail();
                $lot = InventoryLotBalance::where('inventory_lot_receipt_id', $receipt->id)->lockForUpdate()->first();
                abort_unless($lot, 409, 'Verifica y asigna el lote antes de contar su saldo.');
                abort_unless($lot->revision === (int) $data['lot_revision'] && bccomp($lot->quantity, $data['expected_lot_quantity'], 4) === 0, 409, 'El saldo del lote cambio. Actualiza antes de contar.');
                abort_if(bccomp($data['counted_quantity'], $receipt->quantity, 4) > 0, 422, 'El conteo no puede superar lo recibido en esta recepcion.');
                $lotBefore = $lot->quantity;
                $lotCounted = bcadd($data['counted_quantity'], '0', 4);
                $data['counted_quantity'] = bcadd($before, bcsub($lotCounted, $lotBefore, 4), 4);
                abort_unless(bccomp($data['counted_quantity'], '0', 4) >= 0 && bccomp($data['counted_quantity'], '999999999999999.9999', 4) <= 0, 422, 'El ajuste global esta fuera de rango.');
                $lot->quantity = $lotCounted;
                $lot->revision++;
                $lot->save();
            }
            $difference = bcsub($data['counted_quantity'], $before, 4);
            $count = InventoryCount::create(['inventory_lot_receipt_id' => $receipt?->id, 'lot_before_quantity' => $lotBefore, 'lot_counted_quantity' => $lotCounted, 'branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'actor_id' => $actor->id, 'before_quantity' => $before, 'counted_quantity' => $data['counted_quantity'], 'difference' => $difference, 'balance_revision' => $revision, 'item_name' => $item->name, 'unit' => $item->unit, 'confirmed_count' => true, 'reason' => $data['reason'], 'created_at' => now()]);
            $movement = null;
            if (bccomp($difference, '0', 4) !== 0) {
                $movement = $this->record($actor, $item, ['branch_id' => $branch->id, 'revision' => $revision, 'expected_quantity' => $before, 'quantity' => ltrim($difference, '-'), 'direction' => bccomp($difference, '0', 4) > 0 ? 'in' : 'out', 'reason' => $data['reason']], null, $count->id);
            } else {
                $balance ??= new InventoryBalance(['branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'quantity' => '0', 'revision' => 0]);
                $balance->revision++;
                $balance->save();
            }
            if ($receipt) {
                InventoryLotEvent::create(['branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'inventory_lot_receipt_id' => $receipt->id, 'inventory_count_id' => $count->id, 'actor_id' => $actor->id, 'inventory_movement_id' => $movement?->id, 'kind' => 'count', 'purpose' => null, 'before_quantity' => $lotBefore, 'after_quantity' => $lotCounted, 'difference' => $difference, 'balance_revision' => $revision, 'confirmed_quantity' => true, 'reason' => $data['reason'], 'created_at' => now()]);
            }
            Audit::record('inventory.count.recorded', 'Se registro un conteo fisico y su diferencia calculada.', $actor, ['count_id' => $count->id, 'difference' => $difference, 'reason' => $data['reason']]);

            return $count;
        });
    }

    // El evento se deriva del servicio de dominio, nunca de un campo del cliente.
    public function authorizeConsumption(User $actor, string $event): void
    {
        if ($event === 'kitchen_start') {
            Gate::authorize('kitchen.view');
            Gate::authorize('kitchen.operate');
        } else {
            abort_unless(in_array($event, ['order_delivered', 'delivery_handoff'], true), 500);
            Gate::authorize('orders.view');
            if ($event === 'delivery_handoff') {
                abort_unless($actor->can('orders.manage') || $actor->can('deliveries.operate'), 403);
            } else {
                Gate::authorize('orders.manage');
            }
        }
    }

    // Solo desde transiciones operativas bajo Tenant lock; nunca acepta lotes del cliente.
    public function consumePreparation(User $actor, InventoryItem $item, int $branchId, string $quantity, bool $fefo, bool $unassigned, string $event = 'kitchen_start'): array
    {
        $this->authorizeConsumption($actor, $event);
        abort_unless(DB::transactionLevel() > 0, 500, 'El consumo exige transaccion.');
        Branch::findOrFail($branchId);
        $balance = InventoryBalance::where('branch_id', $branchId)->where('inventory_item_id', $item->id)->lockForUpdate()->first();
        $remaining = $quantity;
        $result = [];
        if ($fefo) {
            $receipts = app(PreparationStock::class)->lots($branchId, $item->id, CarbonImmutable::now());
            $now = CarbonImmutable::now();
            foreach ($receipts as $receipt) {
                if (bccomp($remaining, '0', 4) <= 0) {
                    break;
                }
                // La fecha de cada recepcion conserva su zona de registro; hoy es utilizable.
                if ($receipt->expires_on->format('Y-m-d') < $now->setTimezone($receipt->timezone)->format('Y-m-d')) {
                    continue;
                }
                $lot = InventoryLotBalance::where('inventory_lot_receipt_id', $receipt->id)->lockForUpdate()->first();
                if (! $lot || bccomp($lot->quantity, '0', 4) <= 0) {
                    continue;
                }
                $take = bccomp($remaining, $lot->quantity, 4) < 0 ? $remaining : $lot->quantity;
                $before = $lot->quantity;
                $lot->quantity = bcsub($before, $take, 4);
                $lot->revision++;
                $lot->save();
                $balance->refresh();
                $movement = $this->record($actor, $item, ['branch_id' => $branchId, 'revision' => $balance->revision, 'expected_quantity' => $balance->quantity, 'quantity' => $take, 'direction' => 'out', 'reason' => $event.' FEFO'], null, null, $event === 'kitchen_start' ? 'kitchen' : 'fulfillment');
                $lotEvent = InventoryLotEvent::create(['branch_id' => $branchId, 'inventory_item_id' => $item->id, 'inventory_lot_receipt_id' => $receipt->id, 'actor_id' => $actor->id, 'inventory_movement_id' => $movement->id, 'kind' => 'withdraw', 'purpose' => 'usage', 'before_quantity' => $before, 'after_quantity' => $lot->quantity, 'difference' => bcsub('0', $take, 4), 'balance_revision' => $balance->revision, 'confirmed_quantity' => false, 'reason' => $event.' FEFO automatico', 'created_at' => $now]);
                Audit::record('inventory.lot.consumed', 'Se consumio un lote verificado por FEFO.', $actor, ['event_id' => $lotEvent->id, 'receipt_id' => $receipt->id]);
                $result[] = ['movement' => $movement, 'stock_pool' => 'fefo'];
                $remaining = bcsub($remaining, $take, 4);
            }
        }
        if (bccomp($remaining, '0', 4) > 0) {
            abort_unless($unassigned, 422, 'Lotes FEFO vigentes y verificados insuficientes para '.$item->name.'. No se usan lotes vencidos o sin fecha.');
            $result[] = ['movement' => $this->consumeUnassigned($actor, $item, $branchId, $remaining, $event), 'stock_pool' => 'unassigned'];
        }

        return $result;
    }

    public function consumeUnassigned(User $actor, InventoryItem $item, int $branchId, string $quantity, string $event = 'kitchen_start'): InventoryMovement
    {
        $this->authorizeConsumption($actor, $event);
        abort_unless(DB::transactionLevel() > 0, 500, 'El consumo exige una transaccion de preparacion.');
        Branch::findOrFail($branchId);
        $balance = InventoryBalance::where('branch_id', $branchId)->where('inventory_item_id', $item->id)->lockForUpdate()->first();
        $available = bcsub($balance?->quantity ?? '0', InventoryLotBalance::total($branchId, $item->id), 4);
        abort_if(bccomp($quantity, $available, 4) > 0, 422, 'Stock sin lote insuficiente para '.$item->name.'. Los lotes asignados no se consumen en esta modalidad.');

        return $this->record($actor, $item, ['branch_id' => $branchId, 'revision' => $balance?->revision ?? 0, 'expected_quantity' => $balance?->quantity ?? '0', 'quantity' => $quantity, 'direction' => 'out', 'reason' => $event], null, null, $event === 'kitchen_start' ? 'kitchen' : 'fulfillment');
    }

    // Solo desde ResolveConsumption, que limita la cantidad al consumo original pendiente.
    public function recoverConsumption(User $actor, InventoryItem $item, int $branchId, string $quantity, string $reason, ?InventoryLotReceipt $receipt): InventoryMovement
    {
        Gate::authorize('inventory.manage');
        abort_unless(DB::transactionLevel() > 0, 500, 'La recuperación exige transacción.');
        $balance = InventoryBalance::where('branch_id', $branchId)->where('inventory_item_id', $item->id)->lockForUpdate()->firstOrFail();
        $lot = null;
        if ($receipt) {
            $receipt = InventoryLotReceipt::where('branch_id', $branchId)->where('inventory_item_id', $item->id)->findOrFail($receipt->id);
            abort_unless($receipt->expires_on && $receipt->expires_on->format('Y-m-d') >= CarbonImmutable::today($receipt->timezone)->format('Y-m-d'), 422, 'No se puede recuperar a un lote vencido o sin fecha. Registra la merma si corresponde.');
            $lot = InventoryLotBalance::where('inventory_lot_receipt_id', $receipt->id)->lockForUpdate()->firstOrFail();
            abort_if(bccomp(bcadd($lot->quantity, $quantity, 4), $receipt->quantity, 4) > 0, 422, 'La recuperación supera la capacidad de la recepción original. Revisa el conteo físico.');
        }
        $revision = $balance->revision;
        $movement = $this->record($actor, $item, ['branch_id' => $branchId, 'revision' => $revision, 'expected_quantity' => $balance->quantity, 'quantity' => $quantity, 'direction' => 'in', 'reason' => $reason], null, null, 'recovery');
        if ($lot) {
            $before = $lot->quantity;
            $lot->quantity = bcadd($before, $quantity, 4);
            $lot->revision++;
            $lot->save();
            $event = InventoryLotEvent::create(['branch_id' => $branchId, 'inventory_item_id' => $item->id, 'inventory_lot_receipt_id' => $receipt->id, 'actor_id' => $actor->id, 'inventory_movement_id' => $movement->id, 'kind' => 'recover', 'purpose' => 'recovery', 'before_quantity' => $before, 'after_quantity' => $lot->quantity, 'difference' => $quantity, 'balance_revision' => $revision, 'confirmed_quantity' => true, 'reason' => $reason, 'created_at' => now()]);
            Audit::record('inventory.lot.recovered', 'Se recuperaron ingredientes al lote original.', $actor, ['event_id' => $event->id, 'receipt_id' => $receipt->id]);
        }

        return $movement;
    }

    // Solo desde la transaccion idempotente de ReceivePurchaseOrder.
    public function receivePurchase(User $actor, InventoryItem $item, array $data): InventoryMovement
    {
        Gate::authorize('purchases.receive');
        Gate::authorize('inventory.manage');
        abort_unless(DB::transactionLevel() > 0, 500, 'La recepcion exige transaccion.');

        return $this->record($actor, $item, [...$data, 'direction' => 'in'], null, null, 'purchase');
    }

    private function record(User $actor, InventoryItem $item, array $data, ?int $transferId = null, ?int $countId = null, string $origin = 'manual'): InventoryMovement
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
        abort_if(bccomp($after, InventoryLotBalance::total($branch->id, $item->id), 4) < 0, 422, 'Esta operacion afectaria existencias asignadas. Selecciona el lote o corrige su asignacion primero.');
        abort_unless(bccomp($after, '0', 4) >= 0 && bccomp($after, '999999999999999.9999', 4) <= 0, 422, 'Existencias insuficientes o cantidad fuera de rango.');
        $balance ??= new InventoryBalance(['branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'revision' => 0]);
        $balance->quantity = $after;
        $balance->revision++;
        $balance->save();
        $movement = InventoryMovement::create(['origin' => $origin, 'inventory_count_id' => $countId, 'inventory_transfer_id' => $transferId, 'branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'actor_id' => $actor->id, 'direction' => $data['direction'], 'quantity' => $data['quantity'], 'before_quantity' => $before, 'after_quantity' => $after, 'item_name' => $item->name, 'unit' => $item->unit, 'reason' => $data['reason'], 'created_at' => now()]);
        Audit::record('inventory.movement.recorded', $origin === 'purchase' ? 'Se registro una entrada por recepcion de compra.' : ($origin !== 'manual' ? 'Se registro un consumo operativo.' : 'Se registro un movimiento manual de existencias.'), $actor, ['movement_id' => $movement->id, 'reason' => $data['reason']]);

        return $movement;
    }
}
