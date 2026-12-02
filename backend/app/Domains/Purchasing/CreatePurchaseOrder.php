<?php

namespace App\Domains\Purchasing;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class CreatePurchaseOrder
{
    public function execute(User $actor, array $data): PurchaseOrder
    {
        foreach (['purchases.view', 'purchases.manage', 'catalog.costs', 'inventory.view', 'suppliers.view'] as $permission) {
            Gate::authorize($permission);
        }
        Branch::findOrFail($data['branch_id']);

        return app(IdempotentOperation::class)->run($actor, 'purchase.order.create', $data, PurchaseOrder::class, function ($data) use ($actor) {
            $plan = app(PurchaseOrderPlan::class)->build($actor, $data);
            abort_unless(bccomp($plan['base_total'], $data['expected_base_total'], 4) === 0, 409, 'El importe base no coincide con la revision confirmada.');
            $order = PurchaseOrder::create(collect($plan)->except(['lines', 'basis'])->all() + ['actor_id' => $actor->id, 'revision' => 1, 'reference' => $data['reference'], 'notes' => $data['notes'], 'reason' => $data['reason'], 'created_at' => now()]);
            foreach ($plan['lines'] as $line) {
                $order->lines()->create(['branch_id' => $order->branch_id, ...$line]);
            }
            Audit::record('purchase.order.created', 'Se registro una orden de compra sin recepcion ni pago.', $actor, ['purchase_order_id' => $order->id, 'supplier_id' => $order->supplier_id, 'reason' => $data['reason']]);

            return $order;
        });
    }
}
