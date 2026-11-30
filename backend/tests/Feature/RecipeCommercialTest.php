<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecipeCommercialTest extends TestCase
{
    use RefreshDatabase;

    private $owner;

    private int $product;

    private int $variant;

    private int $item;

    private int $group;

    private array $options;

    private int $category;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = app(RegisterCompany::class)->execute(['company_name' => 'Recetas comerciales', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'recipe-commercial@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->category = $this->postJson('/api/v1/categories', ['name' => 'Pizzas', 'color' => '#7258df', 'is_active' => true])->assertCreated()->json('id');
        $this->product = $this->newProduct('Pizza', 'PIZZA')['id'];
        $this->variant = $this->postJson('/api/v1/products/'.$this->product.'/variants', ['product_revision' => 1, 'currency' => 'COP', 'name' => 'Familiar', 'sku' => 'FAMILIAR', 'sale_price' => '30000', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $g = $this->postJson('/api/v1/products/'.$this->product.'/modifier-groups', ['idempotency_key' => (string) Str::uuid(), 'product_revision' => 2, 'currency' => 'COP', 'name' => 'Preferencias', 'kind' => 'addon', 'min_select' => 0, 'max_select' => 4, 'is_active' => true, 'options' => [['name' => 'Extra queso', 'extra_price' => '1000', 'is_active' => true], ['name' => 'Sin queso', 'extra_price' => '0', 'is_active' => true], ['name' => 'Sustituir queso', 'extra_price' => '0', 'is_active' => true], ['name' => 'Corte especial', 'extra_price' => '0', 'is_active' => true]]])->assertCreated()->json('data');
        $this->group = $g['id'];
        $this->options = $this->getJson('/api/v1/recipes/product-options/'.$this->product)->assertOk()->json('data.options');
        [$this->item,$this->branch] = app(TenantContext::class)->run($this->owner->tenant_id, fn () => [InventoryItem::create(['name' => 'Queso', 'code' => 'QUESO', 'unit' => 'kg'])->id, Branch::firstOrFail()->id]);
    }

    private function newProduct(string $name, string $sku, string $kind = 'regular'): array
    {
        return $this->postJson('/api/v1/products', ['kind' => $kind, 'name' => $name, 'sku' => $sku, 'category_id' => $this->category, 'sale_price' => '18000', 'currency' => 'COP', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data');
    }

    private function body(array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'kind' => 'product', 'revision' => 0, 'product_id' => $this->product, 'product_revision' => 3, 'name' => 'Pizza familiar', 'yield_quantity' => '2', 'yield_unit' => 'unit', 'portions' => 2, 'waste_percent' => '0', 'is_active' => true, 'reason' => 'Configuracion validada', 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '500', 'unit' => 'g']], ...$extra];
    }

    private function effect(string $direction, string $quantity, int $item = 0): array
    {
        return ['inventory_item_id' => $item ?: $this->item, 'direction' => $direction, 'quantity' => $quantity, 'unit' => 'g'];
    }

    private function rule(int $index, array $effects = [], string $mode = 'effects'): array
    {
        return ['modifier_option_id' => $this->options[$index]['id'], 'mode' => $mode, 'effects' => $effects];
    }

    private function order(array $lines): array
    {
        $body = ['branch_id' => $this->branch, 'currency' => 'COP', 'channel' => 'takeaway', 'items' => $lines];
        $preview = $this->postJson('/api/v1/orders/preview', $body)->assertOk()->json('data.items');
        foreach ($body['items'] as $i => &$line) {
            $line['product_revision'] = $preview[$i]['product_revision'];
            $line['expected_unit_price'] = $preview[$i]['expected_unit_price'];
            if (isset($preview[$i]['components'])) {
                $line['components'] = array_map(fn ($c) => array_intersect_key($c, array_flip(['component_id', 'unit_index', 'product_revision', 'expected_tax_revision', 'notes', 'modifiers'])), $preview[$i]['components']);
            }
        }
        unset($line);

        return $this->postJson('/api/v1/orders', [...$body, 'idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
    }

    private function requirements(array $order)
    {
        return $this->getJson('/api/v1/recipes/orders/'.$order['id'].'/requirements?revision='.$order['revision']);
    }

    public function test_exact_variant_recipe_and_per_portion_add_remove_substitution_and_explicit_none(): void
    {
        $otherItem = app(TenantContext::class)->run($this->owner->tenant_id, fn () => InventoryItem::create(['name' => 'Queso alternativo', 'code' => 'ALT', 'unit' => 'kg'])->id);
        $rules = [$this->rule(0, [$this->effect('add', '50')]), $this->rule(1, [$this->effect('remove', '250')]), $this->rule(2, [$this->effect('remove', '250'), $this->effect('add', '200', $otherItem)]), $this->rule(3, [], 'none')];
        $body = $this->body(['variant_id' => $this->variant, 'modifier_rules' => $rules]);
        $v = $this->postJson('/api/v1/recipes', $body)->assertCreated()->json('data');
        $this->postJson('/api/v1/recipes', $body)->assertCreated()->assertJsonPath('data.id', $v['id']);
        $this->postJson('/api/v1/recipes', $this->body(['variant_id' => $this->variant]))->assertConflict();
        $this->postJson('/api/v1/recipes', $this->body())->assertCreated();
        $lines = [];
        foreach ([0, 1, 2, 3] as $index) {
            $lines[] = ['product_id' => $this->product, 'variant_id' => $this->variant, 'quantity' => 2, 'modifiers' => [['group_id' => $this->group, 'option_ids' => [$this->options[$index]['id']]]]];
        }
        $order = $this->order($lines);
        $this->requirements($order)->assertOk()->assertJsonPath('data.complete', true)->assertJsonPath('data.lines.0.ingredients.0.quantity', '0.600000000000')->assertJsonCount(0, 'data.lines.1.ingredients')->assertJsonPath('data.lines.2.ingredients.0.inventory_item_id', $otherItem)->assertJsonPath('data.lines.2.ingredients.0.quantity', '0.400000000000')->assertJsonPath('data.lines.3.ingredients.0.quantity', '0.500000000000');
        $this->assertDatabaseCount('recipe_modifier_rules', 4);
        $this->assertDatabaseCount('recipe_modifier_effects', 4);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_no_variant_fallback_unmapped_option_and_concurrent_order_revision_are_explicit(): void
    {
        $this->postJson('/api/v1/recipes', $this->body())->assertCreated();
        $order = $this->order([['product_id' => $this->product, 'variant_id' => $this->variant, 'quantity' => 1]]);
        $this->requirements($order)->assertOk()->assertJsonPath('data.complete', false)->assertJsonPath('data.lines.0.reason', 'Sin receta activa para este producto y variante.');
        $this->postJson('/api/v1/recipes', $this->body(['variant_id' => $this->variant]))->assertCreated();
        $order = $this->order([['product_id' => $this->product, 'variant_id' => $this->variant, 'quantity' => 1, 'modifiers' => [['group_id' => $this->group, 'option_ids' => [$this->options[0]['id']]]]]]);
        $this->requirements($order)->assertOk()->assertJsonPath('data.complete', false)->assertJsonPath('data.lines.0.unmapped_options.0', $this->options[0]['id']);
        $this->getJson('/api/v1/recipes/orders/'.$order['id'].'/requirements?revision=99')->assertConflict();
    }

    public function test_over_removal_ambiguous_rules_and_audit_failure_roll_back(): void
    {
        $this->postJson('/api/v1/recipes', $this->body(['modifier_rules' => [$this->rule(0, [$this->effect('remove', '251')])]]))->assertUnprocessable();
        $this->postJson('/api/v1/recipes', $this->body(['modifier_rules' => [$this->rule(0, [$this->effect('add', '50')], 'none')]]))->assertUnprocessable();
        $this->postJson('/api/v1/recipes', $this->body(['modifier_rules' => [$this->rule(0, [$this->effect('add', '50'), $this->effect('add', '50')])]]))->assertUnprocessable();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'recipe.version.created') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->body(['variant_id' => $this->variant, 'modifier_rules' => [$this->rule(0, [$this->effect('remove', '200')]), $this->rule(1, [$this->effect('remove', '200')])]]);
        $this->postJson('/api/v1/recipes', $body)->assertServerError();
        $this->assertDatabaseCount('recipe_modifier_rules', 0);
        $this->assertDatabaseCount('recipes', 0);
        $fail = false;
        $this->postJson('/api/v1/recipes', $body)->assertCreated();
        $order = $this->order([['product_id' => $this->product, 'variant_id' => $this->variant, 'quantity' => 1, 'modifiers' => [['group_id' => $this->group, 'option_ids' => [$this->options[0]['id'], $this->options[1]['id']]]]]]);
        $this->requirements($order)->assertUnprocessable();
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_combo_uses_persisted_leaf_quantities_once_and_scoped_order_access(): void
    {
        $leaf = $this->newProduct('Bebida', 'BEBIDA');
        $this->postJson('/api/v1/recipes', $this->body(['product_id' => $leaf['id'], 'product_revision' => 1, 'yield_quantity' => '1', 'portions' => 1]))->assertCreated();
        $root = $this->newProduct('Combo', 'COMBO', 'combo');
        $path = '/api/v1/products/'.$root['id'];
        $component = $this->postJson($path.'/combo-components', ['idempotency_key' => (string) Str::uuid(), 'product_revision' => 1, 'currency' => 'COP', 'component_product_id' => $leaf['id'], 'component_product_revision' => 1, 'units' => 2, 'position' => 0, 'is_active' => true])->assertCreated()->json('data');
        $this->putJson($path.'/combo-settings', ['idempotency_key' => (string) Str::uuid(), 'product_revision' => 2, 'currency' => 'COP', 'allocation_mode' => 'equal'])->assertOk();
        $order = $this->order([['kind' => 'combo', 'product_id' => $root['id'], 'quantity' => 3, 'components' => [['component_id' => $component['id'], 'unit_index' => 0], ['component_id' => $component['id'], 'unit_index' => 1]]]]);
        $this->requirements($order)->assertOk()->assertJsonPath('data.complete', true)->assertJsonCount(2, 'data.lines')->assertJsonPath('data.ingredients.0.quantity', '3.000000000000');
        $this->postJson('/api/v1/recipes', $this->body(['product_id' => $root['id'], 'product_revision' => 3]))->assertUnprocessable();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->requirements($order)->assertNotFound();
        $other = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'recipe-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($other);
        $this->requirements($order)->assertNotFound();
        $this->getJson('/api/v1/recipes/product-options/'.$this->product)->assertNotFound();
    }

    public function test_wrong_product_scopes_permissions_and_immutable_effect_history(): void
    {
        $leaf = $this->newProduct('Otra comida', 'OTRA');
        $variant = $this->postJson('/api/v1/products/'.$leaf['id'].'/variants', ['product_revision' => 1, 'currency' => 'COP', 'name' => 'Otro tamaño', 'sku' => 'OTRA-G', 'sale_price' => '30000', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/recipes', $this->body(['variant_id' => $variant]))->assertNotFound();
        $group = $this->postJson('/api/v1/products/'.$leaf['id'].'/modifier-groups', ['idempotency_key' => (string) Str::uuid(), 'product_revision' => 2, 'currency' => 'COP', 'name' => 'Extras', 'kind' => 'addon', 'min_select' => 0, 'max_select' => 1, 'is_active' => true, 'options' => [['name' => 'Ajena', 'extra_price' => '0', 'is_active' => true]]])->assertCreated();
        $foreignOption = $this->getJson('/api/v1/recipes/product-options/'.$leaf['id'])->assertOk()->json('data.options.0.id');
        $this->postJson('/api/v1/recipes', $this->body(['modifier_rules' => [['modifier_option_id' => $foreignOption, 'mode' => 'none', 'effects' => []]]]))->assertNotFound();
        $body = $this->body(['variant_id' => $this->variant, 'modifier_rules' => [$this->rule(0, [$this->effect('add', '50')])]]);
        $v = $this->postJson('/api/v1/recipes', $body)->assertCreated()->json('data');
        $this->putJson('/api/v1/recipes/'.$v['recipe_id'], $this->body(['revision' => 1, 'variant_id' => $this->variant, 'modifier_rules' => [$this->rule(0, [], 'none')]]))->assertOk();
        $this->getJson('/api/v1/recipes/'.$v['recipe_id'].'/versions')->assertOk()->assertJsonPath('data.1.modifier_rules.0.effects.0.base_quantity', '0.0500')->assertJsonPath('data.0.modifier_rules.0.mode', 'none');
        $order = $this->order([['product_id' => $this->product, 'variant_id' => $this->variant, 'quantity' => 1]]);
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Consulta recetas', 'is_owner' => false]));
        $role->permissions()->attach(Permission::where('key', 'recipes.view')->firstOrFail(), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson('/api/v1/recipes/product-options/'.$this->product)->assertOk();
        $this->requirements($order)->assertForbidden();
        $this->postJson('/api/v1/recipes',$body)->assertForbidden();
        $role->permissions()->detach();
        $this->actingAs($this->owner->fresh())->getJson('/api/v1/recipes/product-options/'.$this->product)->assertForbidden();
    }
}
