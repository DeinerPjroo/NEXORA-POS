<?php

namespace App\Domains\Inventory;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\InventoryConsumptionPolicy;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class SaveConsumptionPolicy
{
    public function save(User $actor, array $data): InventoryConsumptionPolicy
    {
        Gate::authorize('recipes.view');
        Gate::authorize('inventory.view');
        Gate::authorize('recipes.manage');
        Gate::authorize('inventory.manage');
        Branch::findOrFail($data['branch_id']);

        return app(IdempotentOperation::class)->run($actor, 'inventory.consumption.policy', $data, InventoryConsumptionPolicy::class, function ($data) use ($actor) {
            Branch::findOrFail($data['branch_id']);
            $policy = InventoryConsumptionPolicy::firstOrNew(['branch_id' => $data['branch_id']]);
            abort_unless(($policy->exists ? $policy->revision : 0) === (int) $data['revision'], 409, 'La politica cambio. Actualiza su configuracion.');
            abort_if($data['is_enabled'] && ! $data['allow_unassigned'] && ! ($data['allow_fefo'] ?? false), 422, 'Autoriza al menos un origen: lotes FEFO o stock sin lote.');
            $policy->is_enabled = $data['is_enabled'];
            $policy->allow_unassigned = $data['allow_unassigned'];
            $policy->allow_fefo = $data['allow_fefo'] ?? false;
            $policy->consume_without_kitchen = $data['consume_without_kitchen'] ?? false;
            $policy->dispatch_stock_check = $data['dispatch_stock_check'] ?? $policy->dispatch_stock_check ?? 'off';
            $policy->low_capacity_threshold = array_key_exists('low_capacity_threshold', $data) ? $data['low_capacity_threshold'] : $policy->low_capacity_threshold;
            abort_if($policy->dispatch_stock_check !== 'off' && ! $policy->is_enabled, 422, 'Activa el consumo para comprobar ingredientes antes del envio.');
            $policy->revision = $policy->exists ? $policy->revision + 1 : 1;
            $policy->save();
            Audit::record('inventory.consumption.policy', 'Se configuro consumo al iniciar preparacion.', $actor, ['policy_id' => $policy->id, 'revision' => $policy->revision, 'reason' => $data['reason'], 'is_enabled' => $policy->is_enabled, 'allow_unassigned' => $policy->allow_unassigned, 'allow_fefo' => $policy->allow_fefo, 'consume_without_kitchen' => $policy->consume_without_kitchen, 'dispatch_stock_check' => $policy->dispatch_stock_check, 'low_capacity_threshold' => $policy->low_capacity_threshold]);

            return $policy;
        });
    }
}
