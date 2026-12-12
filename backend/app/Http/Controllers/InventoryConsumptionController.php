<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Inventory\ConsumptionReport;
use App\Domains\Inventory\PreparationAvailability;
use App\Domains\Inventory\RecipeCapacity;
use App\Domains\Inventory\ResolveConsumption;
use App\Domains\Inventory\SaveConsumptionPolicy;
use App\Models\Branch;
use App\Models\InventoryConsumption;
use App\Models\InventoryConsumptionEntry;
use App\Models\InventoryConsumptionPolicy;
use App\Models\Order;
use App\Models\Recipe;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

final class InventoryConsumptionController extends Controller
{
    private function authorizeRead(): void
    {
        Gate::authorize('recipes.view');
        Gate::authorize('inventory.view');
    }

    public function context()
    {
        $this->authorizeRead();

        $company = request()->user()->tenant()->firstOrFail();

        return ['branches' => Branch::orderBy('id')->get(['id', 'name', 'is_active']), 'timezone' => $company->timezone, 'business_date' => CarbonImmutable::now($company->timezone)->format('Y-m-d')];
    }

    public function policy(Request $r)
    {
        $this->authorizeRead();
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);

        return ['data' => InventoryConsumptionPolicy::where('branch_id', $d['branch_id'])->first() ?? ['revision' => 0, 'is_enabled' => false, 'allow_unassigned' => false, 'allow_fefo' => false, 'consume_without_kitchen' => false, 'dispatch_stock_check' => 'off', 'low_capacity_threshold' => null]];
    }

    public function savePolicy(Request $r, SaveConsumptionPolicy $s)
    {
        $this->authorizeRead();
        Gate::authorize('recipes.manage');
        Gate::authorize('inventory.manage');
        $d = $r->validate(['tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'branch_id' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0'], 'is_enabled' => ['required', 'boolean'], 'allow_unassigned' => ['required', 'boolean'], 'allow_fefo' => ['sometimes', 'boolean'], 'consume_without_kitchen' => ['sometimes', 'boolean'], 'dispatch_stock_check' => ['sometimes', 'in:off,warn,block'], 'low_capacity_threshold' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'], 'reason' => ['required', 'string', 'min:3', 'max:250']]);

        return ['data' => $s->save($r->user(), $d)];
    }

    public function report(Request $r, ConsumptionReport $service)
    {
        $this->authorizeRead();
        CloudEntitlements::assertModules($r->user()->tenant_id, ['analytics', 'inventory']);
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d'], 'expected_timezone' => ['required', 'string', 'max:64'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $report = $service->read($r->user(), $d);
        $page = $d['page'] ?? 1;
        $paginator = new LengthAwarePaginator(array_slice($report['rows'], ($page - 1) * 20, 20), count($report['rows']), 20, $page, ['path' => $r->url()]);
        $paginator->appends(collect($d)->except('page')->all());

        return JsonResource::collection($paginator)->additional(['summary' => $report['summary'], 'context' => $report['context']]);
    }

    public function capacity(Request $r, Recipe $recipe, RecipeCapacity $service)
    {
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:1']]);

        return ['data' => $service->calculate($recipe, (int) $d['branch_id'], (int) $d['revision'])];
    }

    public function availability(Request $r, Order $order, PreparationAvailability $service)
    {
        $d = $r->validate(['revision' => ['required', 'integer', 'min:1']]);

        return ['data' => $service->order($order, (int) $d['revision'])];
    }

    public function resolve(Request $r, InventoryConsumptionEntry $entry, ResolveConsumption $service)
    {
        $this->authorizeRead();
        Gate::authorize('recipes.manage');
        Gate::authorize('inventory.manage');
        $d = $r->validate(['tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:0'], 'expected_remaining' => ['required', 'string', 'regex:/\A[0-9]{1,15}(?:\.[0-9]{1,4})?\z/'], 'quantity' => ['required', 'string', 'regex:/\A[0-9]{1,15}(?:\.[0-9]{1,4})?\z/'], 'kind' => ['required', 'in:waste,recover'], 'confirmed_quantity' => ['required', 'accepted'], 'reason' => ['required', 'string', 'min:3', 'max:250']]);

        return ['data' => $service->execute($r->user(), $entry, $d)];
    }

    public function index(Request $r)
    {
        $this->authorizeRead();
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'order_id' => ['sometimes', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);
        if (isset($d['order_id'])) {
            Order::where('branch_id', $d['branch_id'])->findOrFail($d['order_id']);
        }

        return JsonResource::collection(InventoryConsumption::where('branch_id', $d['branch_id'])->when($d['order_id'] ?? null, fn ($q, $id) => $q->where('order_id', $id))->with('entries.lotEvent', 'entries.resolutions', 'aliases')->latest('id')->paginate(20)->through(fn ($c) => [...$c->only('id', 'order_id', 'order_item_id', 'kitchen_ticket_id', 'event', 'recipe_version_id', 'ordered_quantity', 'recipe_snapshot', 'created_at', 'actor_id'), 'entries' => $c->entries->map(fn ($e) => [...$e->only('id', 'inventory_item_id', 'inventory_movement_id', 'quantity', 'unit', 'item_name', 'stock_pool'), 'lot_receipt_id' => $e->lotEvent?->inventory_lot_receipt_id, ...app(ResolveConsumption::class)->summary($e), 'resolutions' => $e->resolutions->map(fn ($row) => $row->only('id', 'revision', 'kind', 'quantity', 'reason', 'actor_id', 'created_at', 'inventory_movement_id'))]), 'corrections' => $c->aliases->map(fn ($a) => $a->only('order_item_id', 'reason', 'created_at')), ...($r->user()->can('catalog.costs') ? ['cost_snapshot' => $c->cost_snapshot] : [])]));
    }
}
