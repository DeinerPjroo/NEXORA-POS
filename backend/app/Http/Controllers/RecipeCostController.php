<?php

namespace App\Http\Controllers;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Inventory\InventoryCosts;
use App\Domains\Inventory\RecipeCosting;
use App\Domains\Inventory\RecipeRequirements;
use App\Domains\Reporting\RecipeCostExport;
use App\Domains\Reporting\RecipePriceComparison;
use App\Http\Requests\InventoryCostRequest;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryItemCost;
use App\Models\Order;
use App\Models\ProductModifierOption;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class RecipeCostController extends Controller
{
    private function authorizeCosts(): void
    {
        Gate::authorize('recipes.view');
        Gate::authorize('catalog.costs');
    }

    public function context(Request $r)
    {
        $this->authorizeCosts();
        $company = $r->user()->tenant()->firstOrFail();

        return ['branches' => Branch::orderBy('id')->get(['id', 'name', 'is_active']), 'currency' => $company->currency, 'timezone' => $company->timezone, 'business_date' => CarbonImmutable::now($company->timezone)->format('Y-m-d')];
    }

    private function scope(Request $r): array
    {
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'as_of' => ['sometimes', 'date_format:Y-m-d']]);
        $branch = Branch::findOrFail($d['branch_id']);
        $company = $r->user()->tenant()->firstOrFail();
        $date = $d['as_of'] ?? CarbonImmutable::now($company->timezone)->format('Y-m-d');

        return [$branch, $company, CarbonImmutable::createFromFormat('!Y-m-d', $date, $company->timezone)->endOfDay()];
    }

    public function index(Request $r, InventoryCosts $s)
    {
        $this->authorizeCosts();
        [$branch,$company,$at] = $this->scope($r);
        $d = $r->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $page = InventoryItem::when($d['search'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [CatalogSearch::pattern($term)])->orWhereRaw("code LIKE ? ESCAPE '!'", [CatalogSearch::pattern($term)])))->orderBy('name')->orderBy('id')->paginate(20);
        $ids = $page->pluck('id')->all();
        $effective = $s->effective($branch->id, $ids, $at);
        $revisions = InventoryItemCost::where('branch_id', $branch->id)->whereIn('inventory_item_id', $ids)->selectRaw('inventory_item_id, MAX(revision) as latest_revision')->groupBy('inventory_item_id')->get()->keyBy('inventory_item_id');
        $page->through(fn ($i) => [...$i->only('id', 'name', 'code', 'unit'), 'revision' => (int) ($revisions->get($i->id)?->latest_revision ?? 0), 'effective_cost' => $effective[$i->id] ?? null]);

        return JsonResource::collection($page)->additional(['context' => ['currency' => $company->currency, 'timezone' => $company->timezone, 'as_of' => $at->format('Y-m-d')]]);
    }

    public function history(Request $r, InventoryItem $inventoryItem)
    {
        $this->authorizeCosts();
        [$branch] = $this->scope($r);
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return JsonResource::collection(InventoryItemCost::with('actor:id,name')->where('branch_id', $branch->id)->where('inventory_item_id', $inventoryItem->id)->orderByDesc('revision')->paginate(20));
    }

    public function store(InventoryCostRequest $r, InventoryItem $inventoryItem, InventoryCosts $s)
    {
        return response()->json(['data' => $s->save($r->user(), $inventoryItem, $r->validated())], 201);
    }

    public function version(Request $r, Recipe $recipe, RecipeVersion $recipeVersion, RecipeCosting $s)
    {
        $this->authorizeCosts();
        abort_unless($recipeVersion->recipe_id === $recipe->id, 404);
        $d = $r->validate(['option_ids' => ['sometimes', 'array', 'max:20'], 'option_ids.*' => ['required', 'integer', 'min:1', 'distinct'], 'compare' => ['sometimes', 'boolean'], 'channel' => ['required_if:compare,1', 'in:dine_in,takeaway,delivery'], 'export' => ['sometimes', 'boolean']]);
        if ($d['compare'] ?? false) {
            Gate::authorize('catalog.view');
        }

        return DB::transaction(function () use ($r, $recipe, $recipeVersion, $s, $d) {
            Tenant::whereKey($r->user()->tenant_id)->lockForUpdate()->firstOrFail();
            [$branch,$company,$at] = $this->scope($r);

            $options = array_map('intval', $d['option_ids'] ?? []);
            if ($options !== []) {
                abort_unless($recipe->kind === 'product' && ProductModifierOption::where('product_id', $recipe->product_id)->where('is_active', true)->whereHas('modifierGroup', fn ($q) => $q->where('is_active', true))->whereIn('id', $options)->count() === count($options), 422, 'Las opciones no estan disponibles para esta receta.');
            }

            $base = $s->version($recipeVersion, $branch->id, $at, $company->currency);
            $portion = $options === [] ? null : $s->selectedPortion($recipeVersion, $branch->id, $at, $company->currency, $options);
            $cost = $portion !== null ? $portion['total_cost'] : $base['cost_per_portion'];

            $result = [...$base, 'branch_id' => $branch->id, 'as_of' => $at->format('Y-m-d'), 'timezone' => $company->timezone, 'selected_portion' => $portion, 'comparison' => ($d['compare'] ?? false) ? app(RecipePriceComparison::class)->read($recipe, $branch, $company, $d['channel'], $options, $cost) : null];

            return ($d['export'] ?? false) ? app(RecipeCostExport::class)->build($recipeVersion, $branch, $company, $result, $options) : ['data' => $result];
        });
    }

    public function order(Request $r, Order $order, RecipeCosting $s, RecipeRequirements $requirements)
    {
        $this->authorizeCosts();
        Gate::authorize('orders.view');
        $d = $r->validate(['revision' => ['required', 'integer', 'min:1'], 'as_of' => ['sometimes', 'date_format:Y-m-d']]);

        return DB::transaction(function () use ($r, $order, $d, $s, $requirements) {
            Tenant::whereKey($r->user()->tenant_id)->lockForUpdate()->firstOrFail();
            $order = Order::findOrFail($order->id);
            abort_unless($order->revision === (int) $d['revision'], 409, 'El pedido cambio. Consulta su revision vigente.');
            $company = $r->user()->tenant()->firstOrFail();
            $date = $d['as_of'] ?? CarbonImmutable::now($company->timezone)->format('Y-m-d');
            $at = CarbonImmutable::createFromFormat('!Y-m-d', $date, $company->timezone)->endOfDay();
            $plan = $requirements->order($order);
            $cost = $s->ingredients($plan['ingredients'], $order->branch_id, $at, $company->currency, $plan['complete']);
            unset($cost['raw_known_cost']);

            return ['data' => [...$cost, 'order_id' => $order->id, 'order_revision' => $order->revision, 'as_of' => $date, 'basis' => 'Estimacion del pedido con recetas y costos registrados para la fecha; sin costo historico de preparacion ni valoracion contable.']];
        });
    }
}
