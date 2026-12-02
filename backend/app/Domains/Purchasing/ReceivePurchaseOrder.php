<?php

namespace App\Domains\Purchasing;

use App\Domains\Identity\Audit;
use App\Domains\Inventory\InventoryOperations;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Operations\Money;
use App\Models\Branch;
use App\Models\InventoryBalance;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderEvent;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ReceivePurchaseOrder
{
    private function authorize(): void
    {
        foreach (['purchases.view', 'purchases.receive', 'catalog.costs', 'inventory.view', 'inventory.manage'] as $key) {
            Gate::authorize($key);
        }
    }

    public function progress(PurchaseOrder $order): array
    {
        $received = [];
        foreach (PurchaseReceiptLine::where('purchase_order_id', $order->id)->lazyById(500) as $line) {
            $received[$line->purchase_order_line_id] = bcadd($received[$line->purchase_order_line_id] ?? '0', $line->quantity, 4);
        }
        $lines = [];
        $order->loadMissing('lines');
        foreach ($order->lines as $line) {
            $total = $received[$line->id] ?? '0.0000';
            $lines[$line->id] = ['id' => $line->id, 'inventory_item_id' => $line->inventory_item_id, 'name' => $line->item_name, 'unit' => $line->unit, 'ordered_quantity' => $line->quantity, 'received_quantity' => $total, 'remaining_quantity' => bcsub($line->quantity, $total, 4)];
        }

        return $lines;
    }

    public function context(PurchaseOrder $order): array
    {
        $this->authorize();

        return DB::transaction(function () use ($order) {
            $order = PurchaseOrder::with('latestEvent')->findOrFail($order->id);
            abort_unless(in_array($order->status, ['registered', 'partially_received'], true), 409, 'Esta orden no admite nuevas recepciones.');
            abort_unless(Branch::findOrFail($order->branch_id)->is_active, 409, 'La sucursal esta inactiva.');
            $lines = $this->progress($order);
            foreach ($lines as &$line) {
                $balance = InventoryBalance::where('branch_id', $order->branch_id)->where('inventory_item_id', $line['inventory_item_id'])->first();
                $line['stock_revision'] = $balance?->revision ?? 0;
                $line['stock_quantity'] = $balance?->quantity ?? '0.0000';
            }
            unset($line);

            return ['order_id' => $order->id, 'revision' => $order->state_revision, 'timezone' => auth()->user()->tenant()->firstOrFail()->timezone, 'lines' => array_values($lines)];
        });
    }

    public function execute(User $actor, PurchaseOrder $order, array $data): PurchaseReceipt
    {
        $this->authorize();
        PurchaseOrder::findOrFail($order->id);

        return app(IdempotentOperation::class)->run($actor, 'purchase.order.receive.'.$order->id, $data, PurchaseReceipt::class, function ($data) use ($actor, $order) {
            $order = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($order->status, ['registered', 'partially_received'], true), 409, 'Esta orden no admite nuevas recepciones.');
            abort_unless($order->state_revision === (int) $data['revision'], 409, 'La orden cambio. Actualiza los pendientes de recepcion.');
            abort_unless(filter_var($data['confirmed_received'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma la recepcion fisica.');
            abort_unless(Branch::findOrFail($order->branch_id)->is_active, 409, 'La sucursal esta inactiva.');
            $lines = $this->progress($order);
            $selected = [];
            abort_unless(count($data['items']) >= 1 && count($data['items']) <= 50, 422, 'Selecciona de 1 a 50 lineas.');
            foreach ($data['items'] as $row) {
                $id = $row['purchase_order_line_id'];
                abort_unless(isset($lines[$id]), 404);
                abort_if(isset($selected[$id]), 422, 'Una linea solo puede recibirse una vez en el mismo lote de registro.');
                $line = $lines[$id];
                $quantity = Money::bounded($row['quantity']);
                abort_unless(bccomp($line['remaining_quantity'], $row['expected_remaining'], 4) === 0, 409, 'La cantidad pendiente cambio.');
                abort_unless(bccomp($quantity, '0', 4) > 0 && bccomp($quantity, $line['remaining_quantity'], 4) <= 0, 422, 'La cantidad supera el pendiente de la orden.');
                abort_if($line['unit'] === 'unit' && bccomp($quantity, bcadd($quantity, '0', 0), 4) !== 0, 422, 'Las unidades no admiten fracciones.');
                $lot = $row['lot'] ?? null;
                if ($lot !== null) {
                    abort_unless(isset($lot['code'], $lot['assign_verified']) && trim($lot['code']) !== '', 422, 'Declara el codigo y la verificacion del lote.');
                    abort_unless(isset($data['expected_timezone']) && $data['expected_timezone'] === $actor->tenant()->firstOrFail()->timezone, 409, 'Actualiza la zona de registro del lote.');
                }
                abort_unless(($lot !== null && filter_var($lot['assign_verified'], FILTER_VALIDATE_BOOLEAN)) || filter_var($data['accept_unassigned_stock'], FILTER_VALIDATE_BOOLEAN), 422, 'Autoriza explicitamente el ingreso sin asignacion de lote.');
                $selected[$id] = [...$row, 'quantity' => $quantity];
                $lines[$id]['remaining_quantity'] = bcsub($line['remaining_quantity'], $quantity, 4);
            }
            $complete = collect($lines)->every(fn ($line) => bccomp($line['remaining_quantity'], '0', 4) === 0);
            $event = PurchaseOrderEvent::create(['branch_id' => $order->branch_id, 'purchase_order_id' => $order->id, 'actor_id' => $actor->id, 'revision' => $order->state_revision + 1, 'kind' => $complete ? 'received' : 'partially_received', 'reason' => $data['reason'], 'created_at' => now()]);
            $receipt = PurchaseReceipt::create(['branch_id' => $order->branch_id, 'purchase_order_id' => $order->id, 'purchase_order_event_id' => $event->id, 'actor_id' => $actor->id, 'revision' => $event->revision, 'reference' => $data['reference'], 'reason' => $data['reason'], 'confirmed_received' => true, 'accept_unassigned_stock' => filter_var($data['accept_unassigned_stock'], FILTER_VALIDATE_BOOLEAN), 'created_at' => now()]);
            foreach ($selected as $id => $row) {
                $line = $lines[$id];
                $movement = app(InventoryOperations::class)->receivePurchase($actor, InventoryItem::findOrFail($line['inventory_item_id']), ['branch_id' => $order->branch_id, 'revision' => $row['stock_revision'], 'expected_quantity' => $row['expected_stock_quantity'], 'quantity' => $row['quantity'], 'reason' => $data['reason']]);
                $lotReceipt = ! empty($row['lot']) ? app(InventoryOperations::class)->attachPurchaseLot($actor, $movement, $row['lot'], $data['expected_timezone'], $data['reason']) : null;
                $receipt->lines()->create(['branch_id' => $order->branch_id, 'purchase_order_id' => $order->id, 'purchase_order_line_id' => $id, 'inventory_item_id' => $line['inventory_item_id'], 'inventory_movement_id' => $movement->id, 'inventory_lot_receipt_id' => $lotReceipt?->id, 'quantity' => $row['quantity'], 'item_name' => $line['name'], 'unit' => $line['unit']]);
            }
            Audit::record('purchase.order.received', 'Se registro una recepcion fisica parcial o completa de compra.', $actor, ['purchase_order_id' => $order->id, 'receipt_id' => $receipt->id, 'event_id' => $event->id, 'reason' => $data['reason']]);

            return $receipt;
        });
    }
}
