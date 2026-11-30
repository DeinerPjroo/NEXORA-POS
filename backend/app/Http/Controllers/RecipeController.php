<?php

namespace App\Http\Controllers;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Inventory\RecipeExpansion;
use App\Domains\Inventory\SaveRecipe;
use App\Http\Requests\RecipeRequest;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

final class RecipeController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('recipes.view');
        $d = $r->validate(['kind' => ['sometimes', 'in:product,virtual'], 'search' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1']]);

        return JsonResource::collection(Recipe::where('kind', $d['kind'] ?? 'product')->with(['product:id,name,revision,kind', 'current.ingredients', 'current.components', 'current.actor:id,name'])->when($d['search'] ?? null, fn ($q, $s) => $q->whereHas('current', fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [CatalogSearch::pattern($s)])))->latest('id')->paginate(20));
    }

    public function options(Request $r)
    {
        Gate::authorize('recipes.view');
        $d = $r->validate(['search' => ['nullable', 'string', 'max:100'], 'kind' => ['required', 'in:products,ingredients,subrecipes'], 'page' => ['sometimes', 'integer', 'min:1']]);
        if ($d['kind'] === 'subrecipes') {
            return JsonResource::collection(Recipe::where('kind', 'virtual')->with('current')->whereHas('current', fn ($q) => $q->where('is_active', true)->when($d['search'] ?? null, fn ($q, $s) => $q->whereRaw("name LIKE ? ESCAPE '!'", [CatalogSearch::pattern($s)])))->orderBy('id')->paginate(20)->through(fn ($recipe) => ['id' => $recipe->current->id, 'name' => $recipe->current->name, 'version' => $recipe->current->version, 'unit' => $recipe->current->yield_unit, 'recipe_id' => $recipe->id]));
        }
        $q = $d['kind'] === 'products' ? Product::where('kind', 'regular')->select('id', 'name', 'revision') : InventoryItem::select('id', 'name', 'unit');

        return JsonResource::collection($q->when($d['search'] ?? null, fn ($q, $s) => $q->whereRaw("name LIKE ? ESCAPE '!'", [CatalogSearch::pattern($s)]))->orderBy('name')->orderBy('id')->paginate(20));
    }

    public function versions(Request $r, Recipe $recipe)
    {
        Gate::authorize('recipes.view');
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return JsonResource::collection(RecipeVersion::with('ingredients', 'components', 'actor:id,name')->where('recipe_id', $recipe->id)->orderByDesc('version')->paginate(10));
    }

    public function store(RecipeRequest $r, SaveRecipe $s)
    {
        return response()->json(['data' => $s->execute($r->user(), $r->validated())->load('ingredients', 'components')], 201);
    }

    public function update(RecipeRequest $r, Recipe $recipe, SaveRecipe $s)
    {
        return ['data' => $s->execute($r->user(), $r->validated(), $recipe)->load('ingredients', 'components')];
    }

    public function expansion(Recipe $recipe, RecipeVersion $recipeVersion, RecipeExpansion $s)
    {
        Gate::authorize('recipes.view');
        abort_unless($recipeVersion->recipe_id === $recipe->id, 404);

        return ['data' => $s->expand($recipeVersion), 'basis' => 'Rendimiento completo; desglose teorico a escala12, sin movimientos de inventario.'];
    }
}
