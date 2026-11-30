<?php

namespace App\Domains\Inventory;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductModifierOption;
use App\Models\ProductVariant;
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
            $variant = isset($data['variant_id']) ? ProductVariant::where('product_id', $product?->id)->findOrFail($data['variant_id']) : null;
            abort_if($kind === 'virtual' && (! empty($data['modifier_rules']) || $variant), 422, 'Una subreceta no recibe variantes ni modificadores comerciales.');
            abort_if(empty($data['ingredients']) && empty($data['components']), 422, 'Agrega insumos o subrecetas.');
            if ($recipe) {
                $recipe = Recipe::findOrFail($recipe->id);
                abort_unless($recipe->revision === (int) $data['revision'] && $recipe->product_id === $product?->id && $recipe->variant_id === $variant?->id && $recipe->kind === $kind, 409, 'La receta cambio o el producto/variante no coincide.');
            } else {
                abort_unless((int) $data['revision'] === 0, 409, 'Revision inicial invalida.');
                abort_if($product && Recipe::where('product_id', $product->id)->where('variant_id', $variant?->id)->exists(), 409, 'Este producto y variante ya tienen una receta. Edita la existente.');
                $recipe = Recipe::create(['product_id' => $product?->id, 'variant_id' => $variant?->id, 'kind' => $kind, 'revision' => 0]);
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
            $base = collect(app(RecipeExpansion::class)->expand($version))->keyBy('inventory_item_id');
            $totalEffects = 0;
            foreach ($data['modifier_rules'] ?? [] as $rule) {
                $option = ProductModifierOption::where('product_id', $product->id)->findOrFail($rule['modifier_option_id']);
                abort_unless(($rule['mode'] === 'none' && empty($rule['effects'])) || ($rule['mode'] === 'effects' && ! empty($rule['effects'])), 422, 'Declara efectos o marca sin efecto de inventario, sin mezclarlos.');
                $totalEffects += count($rule['effects']);
                abort_if($totalEffects > 500, 422, 'La receta supera 500 efectos de modificadores.');
                $saved = $version->modifierRules()->create(['recipe_id' => $recipe->id, 'product_id' => $product->id, 'modifier_option_id' => $option->id, 'option_name' => $option->name, 'mode' => $rule['mode']]);
                $seen = [];
                foreach ($rule['effects'] as $effect) {
                    $key = $effect['inventory_item_id'].':'.$effect['direction'];
                    abort_if(isset($seen[$key]), 422, 'No repitas un insumo y accion dentro de la misma regla.');
                    $seen[$key] = true;
                    $item = InventoryItem::findOrFail($effect['inventory_item_id']);
                    $quantity = app(RecipeUnits::class)->convert($effect['quantity'], $effect['unit'], $item->unit);
                    if ($effect['direction'] === 'remove') {
                        $available = bcdiv($base->get($item->id)['quantity'] ?? '0', (string) $version->portions, 12);
                        abort_if(bccomp($quantity, $available, 12) > 0, 422, 'No puedes retirar mas cantidad que la incluida por porcion.');
                    }
                    $saved->effects()->create([...$effect, 'item_name' => $item->name, 'base_quantity' => $quantity, 'base_unit' => $item->unit]);
                }
            }
            Audit::record('recipe.version.created', 'Se registro una version de receta.', $actor, ['recipe_id' => $recipe->id, 'version' => $version->version]);

            return $version;
        });
    }
}
