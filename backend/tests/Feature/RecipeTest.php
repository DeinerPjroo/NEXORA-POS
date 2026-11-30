<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecipeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $product;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = app(RegisterCompany::class)->execute(['company_name' => 'Recetas', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'recipe@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        $category = $this->postJson('/api/v1/categories', ['name' => 'Pizzas', 'color' => '#7258df', 'is_active' => true])->assertCreated()->json('id');
        $this->product = $this->postJson('/api/v1/products', ['name' => 'Pizza', 'sku' => 'PIZZA', 'category_id' => $category, 'sale_price' => '18000', 'currency' => 'COP', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $this->item = $this->postJson('/api/v1/inventory/items', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->assertCreated()->json('data.id');
    }

    private function body(array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'revision' => 0, 'product_id' => $this->product, 'product_revision' => 1, 'name' => 'Masa pizza', 'description' => 'Base por pizza', 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => 1, 'waste_percent' => '2.50', 'is_active' => true, 'reason' => 'Receta inicial validada', 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '250', 'unit' => 'g']], ...$extra];
    }

    public function test_versions_conversion_idempotency_activation_and_no_stock_or_money_changes(): void
    {
        $body = $this->body();
        $v = $this->postJson('/api/v1/recipes', $body)->assertCreated()->assertJsonPath('data.ingredients.0.base_quantity', '0.2500')->json('data');
        $id = $v['recipe_id'];
        $this->postJson('/api/v1/recipes', $body)->assertCreated()->assertJsonPath('data.id', $v['id']);
        $this->postJson('/api/v1/recipes', [...$body, 'name' => 'Otro'])->assertConflict();
        $this->postJson('/api/v1/recipes', $this->body())->assertConflict();
        $update = $this->body(['revision' => 1, 'is_active' => false, 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '300', 'unit' => 'g']]]);
        $this->putJson('/api/v1/recipes/'.$id, $update)->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.is_active', false);
        $this->putJson('/api/v1/recipes/'.$id, $this->body(['revision' => 1]))->assertConflict();
        $this->getJson('/api/v1/recipes?search=Masa')->assertOk()->assertJsonPath('data.0.revision', 2)->assertJsonPath('data.0.current.ingredients.0.base_quantity', '0.3000');
        $this->getJson('/api/v1/recipes/'.$id.'/versions')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.1.ingredients.0.quantity', '250.0000')->assertJsonPath('data.1.is_active', true);
        $this->assertDatabaseCount('recipe_versions', 2);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_invalid_dimensions_precision_foreign_ingredients_product_revision_and_duplicates(): void
    {
        foreach (['ml', 'unit'] as $unit) {
            $this->postJson('/api/v1/recipes', $this->body(['ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '250', 'unit' => $unit]]]))->assertUnprocessable();
        }
        $this->postJson('/api/v1/recipes', $this->body(['ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '0.01', 'unit' => 'g']]]))->assertUnprocessable();
        $this->postJson('/api/v1/recipes', $this->body(['ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '250', 'unit' => 'g'], ['inventory_item_id' => (string) $this->item, 'quantity' => '1', 'unit' => 'kg']]]))->assertUnprocessable();
        $this->postJson('/api/v1/recipes', $this->body(['product_revision' => 2]))->assertConflict();
        $this->postJson('/api/v1/recipes', $this->body(['tenant_id' => $this->owner->tenant_id]))->assertUnprocessable();
        $this->assertDatabaseCount('recipes', 0);
        $this->assertDatabaseCount('recipe_versions', 0);
        $oil = $this->postJson('/api/v1/inventory/items', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Aceite', 'code' => 'OIL', 'unit' => 'l'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/recipes', $this->body(['ingredients' => [['inventory_item_id' => $oil, 'quantity' => '20', 'unit' => 'ml']]]))->assertCreated()->assertJsonPath('data.ingredients.0.base_quantity', '0.0200');
    }

    public function test_tenant_permissions_replay_and_options_do_not_leak_catalog_costs(): void
    {
        $body = $this->body();
        $id = $this->postJson('/api/v1/recipes', $body)->assertCreated()->json('data.recipe_id');
        $foreign = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'other-recipe@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($foreign)->getJson('/api/v1/recipes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/recipes/'.$id.'/versions')->assertNotFound();
        $this->postJson('/api/v1/recipes', $this->body())->assertNotFound();
        $this->putJson('/api/v1/recipes/'.$id, $this->body(['revision' => 1]))->assertNotFound();
        $foreignItem = $this->postJson('/api/v1/inventory/items', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Ajena', 'code' => 'AJENA', 'unit' => 'kg'])->assertCreated()->json('data.id');
        $this->actingAs($this->owner)->putJson('/api/v1/recipes/'.$id, $this->body(['revision' => 1, 'ingredients' => [['inventory_item_id' => $foreignItem, 'quantity' => '1', 'unit' => 'kg']]]))->assertNotFound();
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Lector recetas', 'is_owner' => false]));
        $role->permissions()->attach(Permission::where('key', 'recipes.view')->firstOrFail(), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->getJson('/api/v1/recipes')->assertOk();
        $this->getJson('/api/v1/recipes/options?kind=products')->assertOk()->assertJsonMissingPath('data.0.cost_price');
        $this->postJson('/api/v1/recipes', $body)->assertForbidden();
        $this->putJson('/api/v1/recipes/'.$id, $this->body(['revision' => 1]))->assertForbidden();
        $role->permissions()->detach();
        $this->actingAs($this->owner->fresh())->getJson('/api/v1/recipes')->assertForbidden();
    }

    public function test_audit_failure_rolls_back_recipe_version_and_uuid(): void
    {
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'recipe.version.created') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->body();
        $this->postJson('/api/v1/recipes', $body)->assertServerError();
        $this->assertDatabaseCount('recipes', 0);
        $this->assertDatabaseCount('recipe_ingredients', 0);
        $fail = false;
        $id = $this->postJson('/api/v1/recipes', $body)->assertCreated()->assertJsonPath('data.version', 1)->json('data.recipe_id');
        $fail = true;
        $update = $this->body(['revision' => 1, 'name' => 'Version nueva']);
        $this->putJson('/api/v1/recipes/'.$id, $update)->assertServerError();
        $this->assertDatabaseHas('recipes', ['id' => $id, 'revision' => 1]);
        $this->assertDatabaseCount('recipe_versions',1);
        $fail = false;
        $this->putJson('/api/v1/recipes/'.$id,$update)->assertOk()->assertJsonPath('data.version',2);
    }
}
