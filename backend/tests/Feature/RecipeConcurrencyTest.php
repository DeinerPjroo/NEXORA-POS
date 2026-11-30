<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductModifierGroup;
use App\Models\ProductModifierOption;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class RecipeConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_competing_recipe_edits_preserve_history_and_same_uuid_replays_once(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Recetas SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'recipe-sql@example.test', 'password' => 'SeguraNexora123']);
        [$product,$item] = app(TenantContext::class)->run($actor->tenant_id, function () {
            $category = Category::create(['name' => 'Carta', 'color' => '#7258df']);

            return [Product::create(['category_id' => $category->id, 'kind' => 'regular', 'name' => 'Pizza', 'sku' => 'PIZZA', 'sale_price' => '18000', 'is_active' => true, 'is_available' => true])->id, InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id];
        });
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        $body = ['idempotency_key' => (string) Str::uuid(), 'revision' => 0, 'product_id' => $product, 'product_revision' => 1, 'name' => 'Pizza base', 'description' => '', 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => 1, 'waste_percent' => '0', 'is_active' => true, 'reason' => 'Version inicial', 'ingredients' => [['inventory_item_id' => $item, 'quantity' => '250', 'unit' => 'g']]];
        $id = $this->postJson('/api/v1/recipes', $body)->assertCreated()->json('data.recipe_id');
        $option = app(TenantContext::class)->run($actor->tenant_id, function () use ($product) {
            $group = new ProductModifierGroup(['name' => 'Extras', 'min_select' => 0, 'max_select' => 1]);
            $group->product_id = $product;
            $group->kind = 'addon';
            $group->save();
            $option = new ProductModifierOption(['name' => 'Extra harina', 'extra_price' => '0']);
            $option->product_id = $product;
            $option->modifier_group_id = $group->id;
            $option->save();

            return $option->id;
        });
        $body['modifier_rules'] = [['modifier_option_id' => $option, 'mode' => 'effects', 'effects' => [['inventory_item_id' => $item, 'direction' => 'add', 'quantity' => '25', 'unit' => 'g']]]];
        $job = ['operation' => 'recipe.save', 'actor_id' => $actor->id, 'resource_id' => $id, 'data' => [...$body, 'idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'name' => 'Version concurrente']];
        $other = $job;
        $other['data']['idempotency_key'] = (string) Str::uuid();
        $accepted = array_column($this->race([$job, $other]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('recipe_versions', 2);
        $job['data']['revision'] = 2;
        $job['data']['idempotency_key'] = (string) Str::uuid();
        $this->assertSame([true, true], array_column($this->race([$job, $job]), 'accepted'));
        $this->assertDatabaseCount('recipe_versions', 3);
        $this->assertDatabaseCount('recipe_modifier_rules', 2);
        $this->assertDatabaseCount('recipe_modifier_effects', 2);
        $this->assertDatabaseHas('recipes', ['id' => $id, 'revision' => 3]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
