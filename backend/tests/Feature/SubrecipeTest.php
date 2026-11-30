<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\InventoryItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubrecipeTest extends TestCase
{
    use RefreshDatabase;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Salsas', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'subrecipe@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->item = app(TenantContext::class)->run($actor->tenant_id, fn () => InventoryItem::create(['name' => 'Tomate', 'code' => 'TOMATE', 'unit' => 'kg'])->id);
    }

    private function body(array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'revision' => 0, 'kind' => 'virtual', 'name' => 'Salsa', 'yield_quantity' => '5', 'yield_unit' => 'kg', 'portions' => 1, 'waste_percent' => '20', 'is_active' => true, 'reason' => 'Preparacion virtual validada', 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '10', 'unit' => 'kg']], ...$extra];
    }

    private function subLine(int $version, string $quantity = '80', string $unit = 'g'): array
    {
        return ['subrecipe_version_id' => $version, 'quantity' => $quantity, 'unit' => $unit];
    }

    public function test_proportional_expansion_aggregates_real_ingredients_and_preserves_pinned_versions(): void
    {
        $sub = $this->postJson('/api/v1/recipes', $this->body())->assertCreated()->json('data');
        $parent = $this->postJson('/api/v1/recipes', $this->body(['name' => 'Pizza virtual', 'yield_quantity' => '1', 'yield_unit' => 'unit', 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '100', 'unit' => 'g']], 'components' => [$this->subLine($sub['id'])]]))->assertCreated()->json('data');
        $url = '/api/v1/recipes/'.$parent['recipe_id'].'/versions/'.$parent['id'].'/expansion';
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.quantity', '0.260000000000');
        $updated = $this->putJson('/api/v1/recipes/'.$sub['recipe_id'], $this->body(['revision' => 1, 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '15', 'unit' => 'kg']]]))->assertOk()->json('data');
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.quantity', '0.260000000000');
        $p2 = $this->putJson('/api/v1/recipes/'.$parent['recipe_id'], $this->body(['revision' => 1, 'ingredients' => [], 'components' => [$this->subLine($updated['id'])]]))->assertOk()->json('data');
        $this->getJson('/api/v1/recipes/'.$parent['recipe_id'].'/versions/'.$p2['id'].'/expansion')->assertOk()->assertJsonPath('data.0.quantity', '0.240000000000');
        $this->getJson('/api/v1/recipes?kind=virtual')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/recipes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/recipes/options?kind=subrecipes&search=Salsa')->assertOk()->assertJsonPath('data.0.version', 2);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_cycles_depth_incompatible_dimensions_and_inactive_sources_are_rejected(): void
    {
        $a = $this->postJson('/api/v1/recipes', $this->body())->assertCreated()->json('data');
        $b = $this->postJson('/api/v1/recipes', $this->body(['ingredients' => [], 'components' => [$this->subLine($a['id'])]]))->assertCreated()->json('data');
        $this->putJson('/api/v1/recipes/'.$a['recipe_id'], $this->body(['revision' => 1, 'ingredients' => [], 'components' => [$this->subLine($b['id'])]]))->assertUnprocessable();
        $this->assertDatabaseCount('recipe_versions', 2);
        $this->postJson('/api/v1/recipes', $this->body(['ingredients' => [], 'components' => [$this->subLine($a['id'], '80', 'ml')]]))->assertUnprocessable();
        $parent = $b;
        for ($i = 0; $i < 3; $i++) {
            $parent = $this->postJson('/api/v1/recipes', $this->body(['ingredients' => [], 'components' => [$this->subLine($parent['id'], '1', 'kg')]]))->assertCreated()->json('data');
        }
        $this->postJson('/api/v1/recipes', $this->body(['ingredients' => [], 'components' => [$this->subLine($parent['id'], '1', 'kg')]]))->assertUnprocessable();
        $this->putJson('/api/v1/recipes/'.$a['recipe_id'], $this->body(['revision' => 1, 'is_active' => false]))->assertOk();
        $this->postJson('/api/v1/recipes', $this->body(['ingredients' => [], 'components' => [$this->subLine($a['id'])]]))->assertUnprocessable();
        $this->getJson('/api/v1/recipes/'.$b['recipe_id'].'/versions/'.$b['id'].'/expansion')->assertOk();
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_cross_tenant_versions_and_mismatched_version_paths_are_hidden(): void
    {
        $a = $this->postJson('/api/v1/recipes', $this->body())->assertCreated()->json('data');
        $b = $this->postJson('/api/v1/recipes', $this->body())->assertCreated()->json('data');
        $this->getJson('/api/v1/recipes/'.$a['recipe_id'].'/versions/'.$b['id'].'/expansion')->assertNotFound();
        $other = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'other-subrecipe@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($other)->postJson('/api/v1/recipes', $this->body(['ingredients' => [], 'components' => [$this->subLine($a['id'])]]))->assertNotFound();
        $this->getJson('/api/v1/recipes/'.$a['recipe_id'].'/versions/'.$a['id'].'/expansion')->assertNotFound();
        $this->assertDatabaseCount('recipes',2);
    }
}
