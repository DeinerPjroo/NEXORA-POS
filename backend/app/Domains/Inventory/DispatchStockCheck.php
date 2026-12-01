<?php

namespace App\Domains\Inventory;

use App\Models\InventoryConsumptionPolicy;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class DispatchStockCheck
{
    public function preview(Order $order, array $itemIds): array
    {
        Gate::authorize('orders.view');
        Gate::authorize('orders.manage');
        $policy = InventoryConsumptionPolicy::where('branch_id', $order->branch_id)->first();
        $mode = $policy?->dispatch_stock_check ?? 'off';
        $result = ['mode' => $mode, 'policy_revision' => $policy?->revision ?? 0, 'status' => 'unchecked', 'requires_confirmation' => false, 'blocked' => false];
        if ($mode === 'off' || ! $itemIds) {
            return $result;
        }
        $availability = app(PreparationAvailability::class)->dispatch($order, $itemIds);
        $issue = ! in_array($availability['status'], ['ready', 'nothing_pending'], true);

        // No exponer saldos/recetas a empleados sin permisos de inventario.
        return [...$result, 'status' => $availability['status'], 'requires_confirmation' => $issue && $mode === 'warn', 'blocked' => $issue && $mode === 'block'];
    }

    public function confirm(User $actor, Order $order, array $itemIds, array $data): ?array
    {
        $check = $this->preview($order, $itemIds);
        if ($check['mode'] === 'off') {
            return null;
        }
        abort_unless(isset($data['stock_policy_revision']) && (int) $data['stock_policy_revision'] === $check['policy_revision'], 409, 'La politica de ingredientes cambio. Revisa el envio.');
        abort_if($check['blocked'], 422, 'Ingredientes insuficientes o configuracion incompleta. La politica impide nuevos envios a cocina.');
        abort_if($check['requires_confirmation'] && ! filter_var($data['acknowledge_stock_warning'] ?? false, FILTER_VALIDATE_BOOLEAN), 422, 'Confirma la advertencia de ingredientes antes de enviar.');

        return [...$check, 'acknowledged_by' => $check['requires_confirmation'] ? $actor->id : null, 'checked_at' => now()->toISOString()];
    }
}
