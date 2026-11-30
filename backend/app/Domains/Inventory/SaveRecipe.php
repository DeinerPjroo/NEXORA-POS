<?php

namespace App\Domains\Inventory;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class SaveRecipe
{
    public function execute(User $actor, array $data, ?Recipe $recipe = null): RecipeVersion
    {
        Gate::authorize('recipes.view');
        Gate::authorize('recipes.manage');

        return app(IdempotentOperation::class)->run($actor, 'recipe.save.'.($recipe?->id ?? 'new'), $data, RecipeVersion::class, function ($data) use ($actor, $recipe) {
            $kind = $data['kind'] ?? 'product';
            $yieldBase = in_array($data['yield_unit'], ['g', 'kg'], true) ? 'kg' : (in_array($data['yield_unit'], ['ml', 'l'], true) ? 'l' : 'unit');
            app(RecipeUnits::class)->convert($data['yield_quantity'], $data['yield_unit'], $yieldBase);
            $product = $kind === 'product' ? Product::findOrFail($data['product_id']) : null;
            if ($product) {
                abort_unless($product->kind === 'regular', 422, 'Los combos se configuraran mediante sus componentes.');
                abort_unless($product->revision === (int) $data['product_revision'], 409, 'El producto cambio. Actualiza su seleccion.');
            }
            abort_if(empty($data['ingredients']) && empty($data['components']), 422, 'Agrega insumos o subrecetas.');
            if ($recipe) {
                $recipe = Recipe::findOrFail($recipe->id);
                abort_unless($recipe->revision === (int) $data['revision'] && $recipe->product_id === $product?->id && $recipe->kind === $kind, 409, 'La receta cambio o el producto no coincide.');
            } else {
                abort_unless((int) $data['revision'] === 0, 409, 'Revision inicial invalida.');
                abort_if($product && Recipe::where('product_id', $product->id)->exists(), 409, 'Este producto ya tiene una receta. Edita la existente.');
                $recipe = Recipe::create(['product_id' => $product?->id, 'kind' => $kind, 'revision' => 0]);
            }
            $ingredients = [];
            foreach ($data['ingredients'] as $line) {
                $item = InventoryItem::findOrFail($line['inventory_item_id']);
                $ingredients[] = [...$line, 'item_name' => $item->name, 'base_unit' => $item->unit, 'base_quantity' => app(RecipeUnits::class)->convert($line['quantity'], $line['unit'], $item->unit)];
            }
            $recipe->increment('revision');
            $version = RecipeVersion::create([...collect($data)->only(['name', 'description', 'yield_quantity', 'yield_unit', 'portions', 'waste_percent', 'is_active', 'reason'])->all(), 'recipe_id' => $recipe->id, 'version' => $recipe->revision, 'actor_id' => $actor->id, 'created_at' => now()]);
            $version->ingredients()->createMany($ingredients);
            $components = [];
            foreach ($data['components'] ?? [] as $line) {
                $sub = RecipeVersion::findOrFail($line['subrecipe_version_id']);
                $root = Recipe::with('current')->findOrFail($sub->recipe_id);
                abort_unless($root->kind === 'virtual' && $sub->is_active && $root->current->is_active, 422, 'Selecciona una version activa de una subreceta virtual activa.');
                $base = in_array($sub->yield_unit, ['g', 'kg'], true) ? 'kg' : (in_array($sub->yield_unit, ['ml', 'l'], true) ? 'l' : 'unit');
                $components[] = [...$line, 'name' => $sub->name, 'base_unit' => $base, 'base_quantity' => app(RecipeUnits::class)->convert($line['quantity'], $line['unit'], $base)];
            }
            $version->components()->createMany($components);
            app(RecipeExpansion::class)->expand($version);
            Audit::record('recipe.version.created', 'Se registro una version de receta.', $actor, ['recipe_id' => $recipe->id, 'version' => $version->version]);

            return $version;
        });
    }
}
