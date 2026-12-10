<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Inventory\RecipeCosting;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryCostTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $item;

    private int $oil;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = app(RegisterCompany::class)->execute(['company_name' => 'Costos', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'cost@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        [$this->item,$this->oil,$this->branch] = app(TenantContext::class)->run($this->owner->tenant_id, fn () => [InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id, InventoryItem::create(['name' => 'Aceite', 'code' => 'ACEITE', 'unit' => 'l'])->id, Branch::firstOrFail()->id]);
    }

    private function body(array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'revision' => 0, 'unit_cost' => '10000', 'currency' => 'COP', 'expected_timezone' => $this->owner->tenant()->firstOrFail()->timezone, 'effective_on' => '2000-01-01', 'source' => 'Compra documentada', 'reason' => 'Costo de referencia autorizado', ...$extra];
    }

    private function url(int $item = 0): string
    {
        return '/api/v1/recipe-costs/items/'.($item ?: $this->item);
    }

    public function test_effective_cost_zero_unknown_future_backdated_and_history_are_distinct(): void
    {
        $body = $this->body();
        $id = $this->postJson($this->url(), $body)->assertCreated()->assertJsonPath('data.unit_cost', '10000.0000')->json('data.id');
        $this->postJson($this->url(), $body)->assertCreated()->assertJsonPath('data.id', $id);
        $this->postJson($this->url(), [...$body, 'unit_cost' => '1'])->assertConflict();
        $this->postJson($this->url(), $this->body(['revision' => 1, 'effective_on' => '2099-01-01', 'unit_cost' => '20000']))->assertCreated();
        $this->postJson($this->url(), $this->body(['revision' => 2, 'effective_on' => '1999-01-01', 'unit_cost' => '30000']))->assertCreated();
        $list = '/api/v1/recipe-costs/items?branch_id='.$this->branch.'&search=Harina&as_of=2026-11-30';
        $this->getJson($list)->assertOk()->assertJsonPath('data.0.revision', 3)->assertJsonPath('data.0.effective_cost.id', $id);
        $this->postJson($this->url(), $this->body(['revision' => 3, 'unit_cost' => '0']))->assertCreated();
        $this->getJson($list)->assertOk()->assertJsonPath('data.0.effective_cost.unit_cost', '0.0000');
        $this->postJson($this->url(), $this->body(['revision' => 4, 'effective_on' => '2001-01-01', 'unit_cost' => null]))->assertCreated();
        $this->getJson($list)->assertOk()->assertJsonPath('data.0.effective_cost.unit_cost', null)->assertJsonPath('data.0.effective_cost.revision', 5);
        $this->getJson('/api/v1/recipe-costs/items?branch_id='.$this->branch.'&search=Harina&as_of=2099-01-02')->assertOk()->assertJsonPath('data.0.effective_cost.unit_cost', '20000.0000');
        $this->getJson($this->url().'/history?branch_id='.$this->branch)->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('data.4.unit_cost', '10000.0000');
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_production_report_reuses_expansion_preserves_unknown_and_exports_full_filter(): void
    {
        $this->recipe();
        $url = '/api/v1/recipe-costs/production/report?branch_id='.$this->branch.'&as_of=2026-11-30&kind=product';
        $this->getJson($url)->assertOk()->assertJsonPath('count', 1)->assertJsonPath('complete_count', 0)->assertJsonPath('data.0.total_cost', null);
        $this->postJson($this->url(), $this->body())->assertCreated();
        $this->postJson($this->url($this->oil), $this->body(['unit_cost' => '5000']))->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('complete_count', 1)->assertJsonPath('data.0.total_cost', '1700.0000')->assertJsonPath('data.0.cost_per_portion', '850.0000')->assertJsonCount(2, 'data.0.ingredients');
        $this->getJson($url.'&status=incomplete')->assertOk()->assertJsonPath('count', 0);
        $result = $this->getJson($url.'&export=1')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('activity_rows.0.6', '1700.0000')->assertJsonPath('summary', [])->json();
        $zip = new \ZipArchive;
        $path = tempnam(sys_get_temp_dir(), 'cost-report-test-');
        try {
            file_put_contents($path, base64_decode($result['spreadsheet_base64'], true));
            $this->assertTrue($zip->open($path));
            $this->assertStringContainsString('1700.0000', $zip->getFromName('xl/worksheets/sheet1.xml'));
            $zip->close();
        } finally {
            unlink($path);
        }
        $other = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Branch::create(['name' => 'Sin costos', 'code' => 'SIN'])->id);
        $this->getJson(str_replace('branch_id='.$this->branch, 'branch_id='.$other, $url))->assertOk()->assertJsonPath('data.0.total_cost', null);
        $this->getJson(str_replace('kind=product', 'kind=virtual', $url))->assertOk()->assertJsonPath('data.0.total_cost', '100000.0000');
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_production_report_enforces_permissions_and_branch_isolation(): void
    {
        $url = '/api/v1/recipe-costs/production/report?branch_id='.$this->branch.'&as_of=2026-11-30&kind=product';
        $other = app(RegisterCompany::class)->execute(['company_name' => 'Ajena', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'cost-other@example.test', 'password' => 'SeguraNexora123']);
        $foreign = app(TenantContext::class)->run($other->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->getJson(str_replace('branch_id='.$this->branch, 'branch_id='.$foreign, $url))->assertNotFound();
        $role = app(TenantContext::class)->run($this->owner->tenant_id, function () {
            $role = Role::create(['name' => 'Solo recetas']);
            $role->permissions()->attach(Permission::where('key', 'recipes.view')->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);

            return $role;
        });
        $this->owner->role_id = $role->id;
        $this->owner->all_branches = false;
        $this->owner->save();
        $employee = $this->owner->fresh();
        $this->actingAs($employee)->getJson($url)->assertForbidden();
        $role->permissions()->detach();
        $role->permissions()->attach(Permission::whereIn('key', ['recipes.view', 'catalog.costs'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->actingAs($employee->fresh())->getJson($url)->assertNotFound();
        $this->actingAs($employee->fresh())->getJson(str_replace('as_of=2026-11-30', 'as_of=invalid', $url))->assertUnprocessable();
    }

    public function test_production_coverage_uses_exact_variant_and_keeps_missing_cost_null(): void
    {
        [$version, $product] = $this->recipe();
        $variant = $this->postJson('/api/v1/products/'.$product.'/variants', ['product_revision' => 1, 'currency' => 'COP', 'name' => 'Familiar', 'sku' => 'PIZZA-FAM', 'sale_price' => '30000', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $url = '/api/v1/recipe-costs/production/report?branch_id='.$this->branch.'&as_of=2026-11-30&kind=missing';
        // An active base recipe must never hide an unmapped variant.
        $this->getJson($url)->assertOk()->assertJsonPath('count', 1)->assertJsonPath('data.0.variant_id', $variant)->assertJsonPath('data.0.issue', 'Sin receta')->assertJsonPath('data.0.total_cost', null)->assertJsonPath('data.0.recipe_id', null);
        $this->getJson($url.'&status=complete')->assertOk()->assertJsonPath('count', 0);
        $export = $this->getJson($url.'&export=1')->assertOk()->assertJsonPath('activity_rows.0.10', 'Sin receta')->assertJsonPath('activity_rows.0.6', 'Desconocido / incompleto')->json();
        $this->assertSame((string) $variant, $export['activity_rows'][0][12]);
        $category = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Product::findOrFail($product)->category_id);
        $plain = $this->postJson('/api/v1/products', ['category_id' => $category, 'name' => 'Sin receta base', 'sku' => 'SIN-RECETA', 'sale_price' => '1000', 'currency' => 'COP', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $this->getJson($url)->assertOk()->assertJsonPath('count', 2);
        $this->postJson('/api/v1/recipes', ['idempotency_key' => (string) Str::uuid(), 'revision' => 0, 'kind' => 'product', 'product_id' => $plain, 'product_revision' => 1, 'name' => 'Receta inactiva', 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => 1, 'waste_percent' => '0', 'is_active' => false, 'reason' => 'Configuracion de prueba', 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '1', 'unit' => 'kg']]])->assertCreated();
        $result = $this->getJson($url)->assertOk()->json('data');
        $row = collect($result)->firstWhere('product_id', $plain);
        $this->assertSame('Receta inactiva', $row['issue']);
        $this->assertNull($row['total_cost']);
        $this->assertNotNull($row['recipe_id']);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_production_coverage_requires_catalog_permission_and_rejects_oversize(): void
    {
        app(TenantContext::class)->run($this->owner->tenant_id, function () {
            $category = Category::create(['name' => 'Cobertura', 'color' => '#7258df', 'is_active' => true]);
            for ($index = 0; $index < 501; $index++) {
                Product::create(['category_id' => $category->id, 'name' => 'Producto '.$index, 'sku' => 'COV-'.$index, 'sale_price' => '1000', 'is_active' => true, 'kind' => 'regular']);
            }
        });
        $url = '/api/v1/recipe-costs/production/report?branch_id='.$this->branch.'&as_of=2026-11-30&kind=missing';
        $this->getJson($url)->assertUnprocessable();
        $this->getJson($url.'&export=1')->assertUnprocessable();
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Costos sin catalogo']));
        $role->permissions()->attach(Permission::whereIn('key', ['recipes.view', 'catalog.costs'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->getJson($url)->assertForbidden();
        $this->getJson($url.'&export=1')->assertForbidden();
    }

    public function test_cost_history_uses_registration_day_snapshots_and_exports_all_pages(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 04:59:59', 'UTC'));
        $this->postJson($this->url(), $this->body())->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 05:00:00', 'UTC'));
        $this->postJson($this->url(), $this->body(['revision' => 1, 'unit_cost' => '0', 'effective_on' => '1999-01-01']))->assertCreated();
        for ($index = 0; $index < 21; $index++) {
            $this->postJson($this->url(), $this->body(['revision' => $index + 2, 'unit_cost' => $index === 0 ? null : '1']))->assertCreated();
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-11 05:00:00', 'UTC'));
        $this->postJson($this->url(), $this->body(['revision' => 23]))->assertCreated();
        app(TenantContext::class)->run($this->owner->tenant_id, fn () => InventoryItem::findOrFail($this->item)->update(['name' => 'Nombre actual cambiado']));
        $url = '/api/v1/recipe-costs/history/report?branch_id='.$this->branch.'&from=2026-12-10&to=2026-12-10&search=Harina';
        $this->getJson($url)->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('counts.total', 22)->assertJsonPath('counts.known', 21)->assertJsonPath('counts.unknown', 1)->assertJsonPath('data.0.item_name', 'Harina');
        $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 22)->assertJsonPath('data.1.unit_cost', '0.0000')->assertJsonPath('data.1.effective_on', '1999-01-01');
        $export = $this->getJson($url.'&page=2&export=1')->assertOk()->assertJsonCount(22, 'activity_rows')->assertJsonPath('count', 22)->assertJsonPath('summary', [])->json();
        $this->assertSame('0.0000', $export['activity_rows'][21][7]);
        $this->assertSame('Desconocido', $export['activity_rows'][20][7]);
        $this->assertStringContainsString('-05:00', $export['activity_rows'][0][1]);
        $this->getJson(str_replace('search=Harina', 'search=Nombre%20actual', $url))->assertOk()->assertJsonPath('counts.total', 0);
        $this->getJson(str_replace('from=2026-12-10', 'from=2024-01-01', $url))->assertUnprocessable();
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_cost_history_enforces_tenant_branch_and_cost_permissions(): void
    {
        $url = '/api/v1/recipe-costs/history/report?branch_id='.$this->branch.'&from=2026-12-10&to=2026-12-10';
        $other = app(RegisterCompany::class)->execute(['company_name' => 'Ajena historial', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'cost-history-other@example.test', 'password' => 'SeguraNexora123']);
        $foreign = app(TenantContext::class)->run($other->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->getJson(str_replace('branch_id='.$this->branch, 'branch_id='.$foreign, $url))->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->getJson($url.'&export=1')->assertNotFound();
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Sin costos historial']));
        $role->permissions()->attach(Permission::where('key', 'recipes.view')->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->getJson($url)->assertForbidden();
        $this->getJson($url.'&export=1')->assertForbidden();
    }

    public function test_production_filters_apply_before_ranking_and_preserve_incomplete_costs(): void
    {
        [$base, $original] = $this->recipe();
        $this->postJson($this->url(), $this->body())->assertCreated();
        $this->postJson($this->url($this->oil), $this->body(['unit_cost' => '5000']))->assertCreated();
        $parent = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Product::findOrFail($original)->category_id);
        $child = $this->postJson('/api/v1/categories', ['name' => 'Hija costos', 'color' => '#7258df', 'is_active' => true, 'parent_id' => $parent, 'parent_revision' => 1])->assertCreated()->json('id');
        $makeProduct = fn ($name, $sku) => $this->postJson('/api/v1/products', ['name' => $name, 'sku' => $sku, 'category_id' => $child, 'sale_price' => '10000', 'currency' => 'COP', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $second = $makeProduct('Porcion mas costosa', 'PORTION-2');
        $third = $makeProduct('Costo desconocido', 'PORTION-3');
        $unknown = app(TenantContext::class)->run($this->owner->tenant_id, fn () => InventoryItem::create(['name' => 'Sin costo', 'code' => 'SIN-COSTO-RANK', 'unit' => 'kg'])->id);
        foreach ([[$second, $this->item, '0.1'], [$third, $unknown, '1']] as [$product, $ingredient, $quantity]) {
            $this->postJson('/api/v1/recipes', ['idempotency_key' => (string) Str::uuid(), 'kind' => 'product', 'revision' => 0, 'product_id' => $product, 'product_revision' => 1, 'name' => 'Receta '.$product, 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => 1, 'waste_percent' => '0', 'is_active' => true, 'reason' => 'Receta de prueba', 'ingredients' => [['inventory_item_id' => $ingredient, 'quantity' => $quantity, 'unit' => 'kg']]])->assertCreated();
        }
        $url = '/api/v1/recipe-costs/production/report?branch_id='.$this->branch.'&as_of=2026-11-30&kind=product';
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.product_id', $original);
        $this->getJson($url.'&sort=portion_desc')->assertOk()->assertJsonPath('data.0.product_id', $second)->assertJsonPath('data.0.cost_per_portion', '1000.0000')->assertJsonPath('data.2.product_id', $third)->assertJsonPath('data.2.cost_per_portion', null);
        $this->getJson($url.'&sort=portion_asc')->assertOk()->assertJsonPath('data.0.product_id', $original)->assertJsonPath('data.2.product_id', $third);
        $this->getJson($url.'&category_id='.$parent)->assertOk()->assertJsonPath('count', 3);
        $this->getJson($url.'&category_id='.$child.'&sort=portion_desc&export=1')->assertOk()->assertJsonPath('count', 2)->assertJsonPath('activity_rows.0.3', 'Porcion mas costosa');
        $this->getJson($url.'&product_id='.$second)->assertOk()->assertJsonPath('count', 1);
        $this->getJson($url.'&product_id='.$original.'&category_id='.$child)->assertOk()->assertJsonPath('count', 0);
        $missing = $makeProduct('Falta receta', 'FILTER-MISSING');
        $this->getJson(str_replace('kind=product', 'kind=missing', $url).'&product_id='.$missing.'&category_id='.$parent)->assertOk()->assertJsonPath('count', 1)->assertJsonPath('data.0.product_id', $missing);
        $this->getJson(str_replace('kind=product', 'kind=virtual', $url).'&product_id='.$second)->assertUnprocessable();
        $other = app(RegisterCompany::class)->execute(['company_name' => 'Filtros ajenos', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'cost-filter-other@example.test', 'password' => 'SeguraNexora123']);
        $foreign = app(TenantContext::class)->run($other->tenant_id, fn () => Category::create(['name' => 'Ajena', 'color' => '#7258df', 'is_active' => true])->id);
        $this->getJson($url.'&category_id='.$foreign)->assertNotFound();
    }

    private function recipe(): array
    {
        $category = $this->postJson('/api/v1/categories', ['name' => 'Carta', 'color' => '#7258df', 'is_active' => true])->assertCreated()->json('id');
        $product = $this->postJson('/api/v1/products', ['category_id' => $category, 'name' => 'Pizza', 'sku' => 'PIZZA', 'sale_price' => '18000', 'currency' => 'COP', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $common = ['idempotency_key' => (string) Str::uuid(), 'kind' => 'virtual', 'revision' => 0, 'name' => 'Masa', 'yield_quantity' => '5', 'yield_unit' => 'kg', 'portions' => 1, 'waste_percent' => '10', 'is_active' => true, 'reason' => 'Receta validada', 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '10', 'unit' => 'kg']]];
        $sub = $this->postJson('/api/v1/recipes', $common)->assertCreated()->json('data');
        $v = $this->postJson('/api/v1/recipes', [...$common, 'idempotency_key' => (string) Str::uuid(), 'kind' => 'product', 'product_id' => $product, 'product_revision' => 1, 'name' => 'Pizza base', 'yield_quantity' => '2', 'yield_unit' => 'unit', 'portions' => 2, 'ingredients' => [['inventory_item_id' => $this->oil, 'quantity' => '20', 'unit' => 'ml']], 'components' => [['subrecipe_version_id' => $sub['id'], 'quantity' => '80', 'unit' => 'g']]])->assertCreated()->json('data');

        return [$v, $product];
    }

    public function test_nested_recipe_costs_round_once_and_incomplete_is_not_zero(): void
    {
        [$v,$product] = $this->recipe();
        $url = '/api/v1/recipe-costs/recipes/'.$v['recipe_id'].'/versions/'.$v['id'].'?branch_id='.$this->branch.'&as_of=2026-11-30';
        $this->getJson($url)->assertOk()->assertJsonPath('data.complete', false)->assertJsonPath('data.total_cost', null)->assertJsonPath('data.known_cost', '0.0000');
        $this->postJson($this->url(), $this->body())->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('data.complete', false)->assertJsonPath('data.known_cost', '1600.0000')->assertJsonPath('data.cost_per_portion', null);
        $this->postJson($this->url($this->oil), $this->body(['unit_cost' => '5000']))->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('data.complete', true)->assertJsonPath('data.total_cost', '1700.0000')->assertJsonPath('data.cost_per_portion', '850.0000')->assertJsonPath('data.cost_per_yield_unit', '850.0000');
        $order = $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $product, 'product_revision' => 1, 'expected_unit_price' => '18000', 'quantity' => 2]]])->assertCreated()->json('data');
        $this->getJson('/api/v1/recipe-costs/orders/'.$order['id'].'?revision=1&as_of=2026-11-30')->assertOk()->assertJsonPath('data.total_cost', '1700.0000');
        $this->getJson('/api/v1/recipe-costs/orders/'.$order['id'].'?revision=9')->assertConflict();
        $this->postJson($this->url($this->oil), $this->body(['revision' => 1, 'unit_cost' => '0']))->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('data.complete', true)->assertJsonPath('data.total_cost', '1600.0000');
        $this->postJson($this->url($this->oil), $this->body(['revision' => 2, 'unit_cost' => null]))->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('data.complete', false)->assertJsonPath('data.total_cost', null);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_stale_context_revision_and_audit_failure_do_not_create_cost_or_uuid(): void
    {
        $this->postJson($this->url(), $this->body(['currency' => 'USD']))->assertConflict();
        $this->postJson($this->url(), $this->body(['expected_timezone' => 'UTC']))->assertConflict();
        $this->postJson($this->url(), $this->body(['unit_cost' => '1.12345']))->assertUnprocessable();
        $this->postJson($this->url(), $this->body(['unit_cost' => '-1']))->assertUnprocessable();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.cost.recorded') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->body();
        $this->postJson($this->url(), $body)->assertServerError();
        $this->assertDatabaseCount('inventory_item_costs', 0);
        $fail = false;
        $this->postJson($this->url(), $body)->assertCreated()->assertJsonPath('data.revision', 1);
        $this->postJson($this->url(), $this->body())->assertConflict();
        $this->assertDatabaseCount('inventory_item_costs', 1);
    }

    public function test_cost_permission_tenant_and_branch_scopes_apply_to_reads_writes_and_replay(): void
    {
        $body = $this->body();
        $this->postJson($this->url(), $body)->assertCreated();
        $other = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'cost-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($other)->postJson($this->url(), $body)->assertNotFound();
        $this->getJson($this->url().'/history?branch_id='.$this->branch)->assertNotFound();
        $this->getJson('/api/v1/recipe-costs/items?branch_id='.$this->branch)->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->postJson($this->url(), $body)->assertNotFound();
        $this->getJson('/api/v1/recipe-costs/items?branch_id='.$this->branch)->assertNotFound();
        $this->owner->all_branches = true;
        $this->owner->save();
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Recetas sin costos', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['recipes.view', 'recipes.manage'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->getJson('/api/v1/recipe-costs/context')->assertForbidden();
        $this->postJson($this->url(), $body)->assertForbidden();
        $role->permissions()->detach();
        $role->permissions()->attach(Permission::whereIn('key', ['recipes.view', 'catalog.costs'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->actingAs($this->owner->fresh())->getJson('/api/v1/recipe-costs/items?branch_id='.$this->branch)->assertOk();
        $this->postJson($this->url(), $body)->assertForbidden();
    }

    public function test_cost_aggregation_rounds_once_and_never_falls_back_to_another_branch(): void
    {
        $this->postJson($this->url(), $this->body(['unit_cost' => '50']))->assertCreated();
        $this->postJson($this->url($this->oil), $this->body(['unit_cost' => '50']))->assertCreated();
        $rows = [['inventory_item_id' => $this->item, 'name' => 'Harina', 'quantity' => '0.0001', 'unit' => 'kg'], ['inventory_item_id' => $this->oil, 'name' => 'Aceite', 'quantity' => '0.0001', 'unit' => 'l']];
        $result = app(TenantContext::class)->run($this->owner->tenant_id, fn () => app(RecipeCosting::class)->ingredients($rows, $this->branch, CarbonImmutable::parse('2026-11-30', 'America/Bogota'), 'COP'));
        $this->assertSame('0.0100', $result['total_cost']);
        $this->assertSame('0.0100', $result['ingredients'][0]['cost']);
        $branch = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Branch::create(['name' => 'Otra sede', 'code' => 'OTRA'])->id);
        $result = app(TenantContext::class)->run($this->owner->tenant_id, fn () => app(RecipeCosting::class)->ingredients($rows, $branch, CarbonImmutable::parse('2026-11-30', 'America/Bogota'), 'COP'));
        $this->assertFalse($result['complete']);
        $this->assertNull($result['total_cost']);
        $this->getJson('/api/v1/recipe-costs/items?branch_id='.$branch)->assertOk()->assertJsonPath('data.0.effective_cost', null);
    }
}
