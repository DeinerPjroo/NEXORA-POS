<?php

namespace App\Domains\Purchasing;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderEvent;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class CancelPurchaseOrder
{
    public function execute(User $actor, PurchaseOrder $order, array $data): PurchaseOrderEvent
    {
        Gate::authorize('purchases.view');
        Gate::authorize('purchases.cancel');
        Gate::authorize('catalog.costs');
        PurchaseOrder::findOrFail($order->id);

        return app(IdempotentOperation::class)->run($actor, 'purchase.order.cancel.'.$order->id, $data, PurchaseOrderEvent::class, function ($data) use ($actor, $order) {
            $order = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $latest = $order->events()->orderByDesc('revision')->first();
            $revision = $latest?->revision ?? $order->revision;
            abort_unless($revision === (int) $data['revision'], 409, 'El estado de la orden cambió. Actualiza su detalle.');
            // Cualquier operacion posterior al registro impide anular la orden original.
            // Las recepciones futuras deben usar este mismo ledger y Tenant lock.
            abort_if($latest !== null, 409, 'Solo puedes anular una orden registrada sin operaciones posteriores.');
            $event = PurchaseOrderEvent::create(['branch_id' => $order->branch_id, 'purchase_order_id' => $order->id, 'actor_id' => $actor->id, 'revision' => $revision + 1, 'kind' => 'cancelled', 'reason' => $data['reason'], 'created_at' => now()]);
            Audit::record('purchase.order.cancelled', 'Se anuló una orden de compra conservando sus importes y líneas.', $actor, ['purchase_order_id' => $order->id, 'event_id' => $event->id, 'reason' => $data['reason']]);

            return $event;
        });
    }
}
