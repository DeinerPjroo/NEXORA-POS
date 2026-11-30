<?php

namespace App\Domains\Inventory;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Operations\Money;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryItemCost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

final class InventoryCosts
{
    public function save(User $actor, InventoryItem $item, array $data): InventoryItemCost
    {
        Gate::authorize('recipes.view');
        Gate::authorize('recipes.manage');
        Gate::authorize('catalog.costs');
        Branch::findOrFail($data['branch_id']);

        return app(IdempotentOperation::class)->run($actor, 'inventory.cost.'.$item->id, $data, InventoryItemCost::class, function ($data) use ($actor, $item) {
            Branch::findOrFail($data['branch_id']);
            $company = $actor->tenant()->firstOrFail();
            abort_unless($company->currency === $data['currency'] && $company->timezone === $data['expected_timezone'], 409, 'La moneda o zona horaria cambio. Actualiza el formulario.');
            $revision = (int) InventoryItemCost::where('branch_id', $data['branch_id'])->where('inventory_item_id', $item->id)->max('revision');
            abort_unless($revision === (int) $data['revision'], 409, 'El costo cambio. Consulta su historial antes de registrar otro.');
            $effective = CarbonImmutable::createFromFormat('!Y-m-d', $data['effective_on'], $company->timezone);
            abort_unless($effective->format('Y-m-d') === $data['effective_on'], 422, 'Esta fecha no existe en la zona horaria elegida.');
            $record = InventoryItemCost::create(['branch_id' => $data['branch_id'], 'inventory_item_id' => $item->id, 'actor_id' => $actor->id, 'revision' => $revision + 1, 'unit_cost' => $data['unit_cost'] === null ? null : Money::bounded($data['unit_cost']), 'currency' => $company->currency, 'unit' => $item->unit, 'item_name' => $item->name, 'effective_on' => $data['effective_on'], 'effective_at' => $effective->setTimezone(config('app.timezone')), 'timezone' => $company->timezone, 'source' => $data['source'], 'reason' => $data['reason'], 'created_at' => now()]);
            Audit::record('inventory.cost.recorded', 'Se registro un costo manual de insumo.', $actor, ['cost_id' => $record->id, 'item_id' => $item->id, 'branch_id' => $record->branch_id, 'revision' => $record->revision]);

            return $record;
        });
    }

    public function effective(int $branch, array $itemIds, CarbonImmutable $cutoff): array
    {
        $at = $cutoff->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');

        return InventoryItemCost::where('branch_id', $branch)->whereIn('inventory_item_id', $itemIds)->where('effective_at', '<=', $at)->whereNotExists(function ($q) use ($at) {
            $q->selectRaw('1')->from('inventory_item_costs as newer')->whereColumn('newer.tenant_id', 'inventory_item_costs.tenant_id')->whereColumn('newer.branch_id', 'inventory_item_costs.branch_id')->whereColumn('newer.inventory_item_id', 'inventory_item_costs.inventory_item_id')->where('newer.effective_at', '<=', $at)->where(fn ($q) => $q->whereColumn('newer.effective_at', '>', 'inventory_item_costs.effective_at')->orWhere(fn ($q) => $q->whereColumn('newer.effective_at', 'inventory_item_costs.effective_at')->whereColumn('newer.revision','>','inventory_item_costs.revision')));
        })->get()->keyBy('inventory_item_id')->all();
    }
}
