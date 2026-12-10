<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Sales\IncludedTax;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\InventoryItem;
use App\Models\OrderItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SalesSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class IngredientProfitabilityTest extends TestCase
{
    use RefreshDatabase;

    private $owner;

    private int $branch;

    private int $category;

    private int $item;

    private int $product;

    private int $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-30 12:00:00'));
        PermissionCatalog::seed();
        $this->owner = app(RegisterCompany::class)->execute(['company_name' => 'Margenes', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'profit@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->category = $this->postJson('/api/v1/categories', ['name' => 'Carta', 'color' => '#7258df', 'is_active' => true])->assertCreated()->json('id');
        [$this->branch,$this->item] = app(TenantContext::class)->run($this->owner->tenant_id, fn () => [Branch::firstOrFail()->id, InventoryItem::create(['name' => 'Queso', 'code' => 'QUESO', 'unit' => 'kg'])->id]);
        $this->postJson('/api/v1/recipe-costs/items/'.$this->item, ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'revision' => 0, 'unit_cost' => '3000', 'currency' => 'COP', 'expected_timezone' => $this->owner->tenant()->firstOrFail()->timezone, 'effective_on' => '2000-01-01', 'source' => 'Compra documentada', 'reason' => 'Costo autorizado'])->assertCreated();
        $this->product = $this->product('Pizza', 'PIZZA', '121');
        $register = $this->getJson('/api/v1/cash/registers')->assertOk()->json('data.0.id');
        $this->cash = $this->postJson('/api/v1/cash/registers/'.$register.'/open', ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '1000', 'currency' => 'COP'])->assertCreated()->json('data.id');
    }

    private function scope(callable $callback)
    {
        return app(TenantContext::class)->run($this->owner->tenant_id, $callback);
    }

    private function product(string $name, string $sku, string $price = '121', bool $recipe = true, string $kind = 'regular'): int
    {
        $id = $this->postJson('/api/v1/products', ['name' => $name, 'sku' => $sku, 'sale_price' => $price, 'currency' => 'COP', 'category_id' => $this->category, 'is_active' => true, 'is_available' => true, 'kind' => $kind])->assertCreated()->json('data.id');
        if ($recipe) {
            $this->postJson('/api/v1/recipes', ['idempotency_key' => (string) Str::uuid(), 'revision' => 0, 'kind' => 'product', 'product_id' => $id, 'product_revision' => 1, 'name' => $name.' base', 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => 1, 'waste_percent' => '0', 'is_active' => true, 'reason' => 'Receta validada', 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => '10', 'unit' => 'g']]])->assertCreated();
        }

        return $id;
    }

    private function configure(array $extra = []): void
    {
        $revision = $this->scope(fn () => SalesSetting::firstOrFail()->revision);
        $this->putJson('/api/v1/sales/settings', ['revision' => $revision, 'confirmed' => true, 'tax_mode' => 'none', 'tax_name' => 'Prueba', 'tax_rate' => '0', 'tip_enabled' => false, ...$extra])->assertOk();
    }

    private function order(array $extra = [], ?array $lines = null): array
    {
        $product = $this->scope(fn () => Product::findOrFail($this->product));

        return $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'channel' => 'takeaway', 'currency' => 'COP', 'items' => $lines ?? [['product_id' => $this->product, 'quantity' => 1, 'product_revision' => $product->revision, 'expected_unit_price' => $product->sale_price, ...($product->tax_profile_id ? ['expected_tax_revision' => 1] : [])]], ...$extra])->assertCreated()->json('data');
    }

    private function collect(array $order, array $adjustments = [], ?string $partial = null): array
    {
        $quote = $this->getJson('/api/v1/orders/'.$order['id'].'/quote?'.http_build_query(['discount_amount' => '0', ...$adjustments]))->assertOk()->json('data');
        $revision = $this->scope(fn () => CashSession::findOrFail($this->cash)->revision);
        $settings = $this->scope(fn () => SalesSetting::firstOrFail()->revision);

        return $this->postJson('/api/v1/orders/'.$order['id'].'/collect', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $this->cash, 'cash_revision' => $revision, 'order_revision' => $order['revision'], 'settings_revision' => $settings, 'discount_amount' => '0', 'discount_reason' => 'Descuento de prueba', 'tip_confirmed' => true, 'expected_total' => bcadd($quote['total'], '0', 2), 'received_amount' => $partial ?? bcadd($quote['total'], '0', 2), ...($partial ? ['payment_amount' => $partial] : []), ...$adjustments])->assertCreated()->json('data');
    }

    private function report(string $extra = '')
    {
        return $this->getJson('/api/v1/recipe-costs/profitability?branch_id='.$this->branch.'&from=2026-11-01&to=2026-11-30&cost_as_of=2026-11-30'.$extra);
    }

    public function test_inclusive_discount_tip_shipping_are_separated_without_mutating_financial_history(): void
    {
        $this->configure(['tax_mode' => 'inclusive', 'tax_rate' => '10', 'tip_enabled' => true, 'tip_tax_mode' => 'included']);
        $profile = $this->postJson('/api/v1/tax-profiles', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Tarifa de prueba', 'price_mode' => 'exclusive', 'is_active' => true, 'rates' => [['name' => 'Prueba', 'rate' => '10']]])->assertCreated()->json('data');
        $this->putJson('/api/v1/deliveries/tariff-settings', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'revision' => 0, 'currency' => 'COP', 'is_enabled' => true, 'default_fee' => '10', 'free_from' => null, 'tax_profile_id' => $profile['id'], 'tax_profile_revision' => 1])->assertOk();
        $fee = $this->postJson('/api/v1/deliveries/fee-preview', ['branch_id' => $this->branch, 'currency' => 'COP', 'product_subtotal' => '121'])->assertOk()->json('data');
        $order = $this->order(['channel' => 'delivery', 'delivery' => ['recipient_name' => 'Cliente', 'phone' => '3001234567', 'address' => 'Calle 10 numero 20', 'fee_policy_revision' => $fee['fee_snapshot']['policy_revision'], 'fee_profile_revision' => 1, 'expected_fee_total' => $fee['fee_total']]]);
        $sale = $this->collect($order, ['discount_amount' => '11', 'tip_amount' => '11']);
        $this->assertSame('132.0000', $sale['total']);
        $before = $this->scope(fn () => Sale::findOrFail($sale['id'])->getAttributes());
        $cashBefore = $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes());
        $this->report()->assertOk()->assertJsonPath('summary.net_revenue', '100.0000')->assertJsonPath('summary.ingredient_cost', '30.0000')->assertJsonPath('summary.ingredient_margin', '70.0000')->assertJsonPath('summary.food_cost_percent', '30.00')->assertJsonPath('summary.ingredient_margin_percent', '70.00');
        $this->report('&scope=filter')->assertOk()->assertJsonPath('summary.net_revenue', '100.0000')->assertJsonPath('summary.ingredient_margin', '70.0000')->assertJsonPath('financial_scope.discount_amount', '11.0000')->assertJsonPath('financial_scope.paid_amount', '132.0000');
        $this->assertSame($before, $this->scope(fn () => Sale::findOrFail($sale['id'])->getAttributes()));
        $this->assertSame($cashBefore, $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes()));
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_historical_filters_keep_allocated_revenue_and_compare_periods_without_reclassification(): void
    {
        $this->configure();
        $this->scope(fn () => Product::findOrFail($this->product)->update(['sale_price' => '100']));
        $child = $this->postJson('/api/v1/categories', ['name' => 'Hija historica', 'parent_id' => $this->category, 'parent_revision' => 1, 'color' => '#7258df', 'is_active' => true])->assertCreated()->json('id');
        $second = $this->product('Bebida comparada', 'COMPARE-SECOND', '100');
        $this->scope(fn () => Product::findOrFail($second)->update(['category_id' => $child]));
        $lines = [['product_id' => $this->product, 'product_revision' => 1, 'expected_unit_price' => '100', 'quantity' => 1], ['product_id' => $second, 'product_revision' => 1, 'expected_unit_price' => '100', 'quantity' => 1]];
        $this->travelTo(Carbon::parse('2026-11-29 12:00:00'));
        $this->collect($this->order([], $lines));
        $this->travelTo(Carbon::parse('2026-11-30 12:00:00'));
        $order = $this->order([], $lines);
        $this->collect($order, ['discount_amount' => '20']);
        $this->scope(fn () => Product::findOrFail($this->product)->update(['category_id' => $child, 'name' => 'Nombre actual distinto']));
        $url = '/api/v1/recipe-costs/profitability?scope=filter&branch_id='.$this->branch.'&from=2026-11-30&to=2026-11-30&cost_as_of=2026-11-30';
        $filter = $url.'&product_id='.$this->product.'&category_id='.$this->category;
        $this->getJson($filter)->assertOk()->assertJsonPath('data.0.name', 'Pizza')->assertJsonPath('summary.net_revenue', '90.0000')->assertJsonPath('summary.ingredient_cost', '30.0000')->assertJsonPath('financial_scope.paid_amount', '180.0000');
        $this->getJson($url.'&category_id='.$child)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.product_id', $second);
        $compare = $filter.'&compare_from=2026-11-29&compare_to=2026-11-29';
        $this->getJson($compare)->assertOk()->assertJsonPath('comparison.summary.net_revenue', '100.0000')->assertJsonPath('comparison.delta.net_revenue', '-10.0000')->assertJsonPath('comparison.delta.ingredient_margin', '-10.0000')->assertJsonPath('comparison.delta.food_cost_percent', '3.33')->assertJsonPath('comparison.financial_scope.paid_amount', '200.0000');
        $export = $this->getJson($compare.'&export=1')->assertOk()->json();
        $this->assertStringContainsString('Comparacion de margen estimado', $export['sections'][3]['title']);
        $this->assertSame('-10.0000', $export['sections'][3]['rows'][0][3]);
        $this->getJson($filter.'&compare_from=2026-11-29')->assertUnprocessable();
        $this->getJson($filter.'&compare_from=2026-01-01&compare_to=2026-11-29')->assertUnprocessable();
        $this->scope(function () use ($order) {
            $item = OrderItem::where('order_id', $order['id'])->where('product_id', $this->product)->firstOrFail();
            $snapshot = $item->price_snapshot;
            unset($snapshot['catalog_category']);
            DB::table('order_items')->where('id', $item->id)->update(['price_snapshot' => json_encode($snapshot)]);
        });
        $this->getJson($filter)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'&product_id='.$this->product)->assertOk()->assertJsonPath('summary.net_revenue', '90.0000');
    }

    public function test_comparison_branch_and_filter_permissions_are_enforced(): void
    {
        $other = $this->scope(fn () => Branch::create(['name' => 'Comparada restringida', 'code' => 'COMPARE-RESTRICTED', 'is_active' => true])->id);
        DB::table('employee_branches')->insert(['tenant_id' => $this->owner->tenant_id, 'user_id' => $this->owner->id, 'branch_id' => $this->branch]);
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->report('&scope=filter')->assertOk();
        $this->report('&scope=filter&compare_from=2026-11-01&compare_to=2026-11-30&compare_branch_id='.$other)->assertNotFound();
        $role = $this->scope(fn () => Role::create(['name' => 'Reportes sin catalogo']));
        $role->permissions()->attach(Permission::whereIn('key', ['recipes.view', 'catalog.costs', 'orders.view', 'sales.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->report('&scope=filter&product_id='.$this->product)->assertForbidden();
    }

    public function test_product_tax_snapshots_exclude_additional_and_included_taxes(): void
    {
        $this->configure(['tax_mode' => 'product']);
        $p = $this->postJson('/api/v1/tax-profiles', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Incluido prueba', 'price_mode' => 'inclusive', 'is_active' => true, 'rates' => [['name' => 'Prueba', 'rate' => '10']]])->assertCreated()->json('data');
        $this->scope(function () use ($p) {
            $product = Product::findOrFail($this->product);
            $product->tax_profile_id = $p['id'];
            $product->save();
        });
        $this->collect($this->order());
        $second = $this->product('Bebida', 'BEBIDA', '100');
        $p2 = $this->postJson('/api/v1/tax-profiles', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Adicional prueba', 'price_mode' => 'exclusive', 'is_active' => true, 'rates' => [['name' => 'Prueba', 'rate' => '10']]])->assertCreated()->json('data');
        $this->scope(function () use ($p2, $second) {
            $product = Product::findOrFail($second);
            $product->tax_profile_id = $p2['id'];
            $product->save();
        });
        $this->collect($this->order([], [['product_id' => $second, 'product_revision' => 1, 'expected_tax_revision' => 1, 'expected_unit_price' => '100', 'quantity' => 1]]));
        $r = $this->report()->assertOk()->assertJsonPath('summary.net_revenue', '210.0000')->assertJsonPath('summary.ingredient_cost', '60.0000')->json('data');
        $this->assertSame(['100.0000', '110.0000'], collect($r)->pluck('net_revenue')->sort()->values()->all());
    }

    public function test_combo_is_one_commercial_product_and_missing_cost_does_not_invent_margin(): void
    {
        $this->configure();
        $root = $this->product('Combo pizza', 'COMBO', '100', false, 'combo');
        $path = '/api/v1/products/'.$root;
        $component = $this->postJson($path.'/combo-components', ['idempotency_key' => (string) Str::uuid(), 'product_revision' => 1, 'currency' => 'COP', 'component_product_id' => $this->product, 'component_product_revision' => 1, 'units' => 2, 'position' => 0, 'is_active' => true])->assertCreated()->json('data');
        $this->putJson($path.'/combo-settings', ['idempotency_key' => (string) Str::uuid(), 'product_revision' => 2, 'currency' => 'COP', 'allocation_mode' => 'equal'])->assertOk();
        $input = ['branch_id' => $this->branch, 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['kind' => 'combo', 'product_id' => $root, 'quantity' => 3, 'components' => [['component_id' => $component['id'], 'unit_index' => 0], ['component_id' => $component['id'], 'unit_index' => 1]]]]];
        $preview = $this->postJson('/api/v1/orders/preview', $input)->assertOk()->json('data.items.0');
        $order = $this->order([], [[...$input['items'][0], 'product_revision' => $preview['product_revision'], 'expected_unit_price' => $preview['expected_unit_price'], 'components' => array_map(fn ($c) => array_intersect_key($c, array_flip(['component_id', 'unit_index', 'product_revision', 'expected_tax_revision'])), $preview['components'])]]);
        $this->collect($order);
        $this->report()->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.kind', 'combo')->assertJsonPath('data.0.quantity', 3)->assertJsonPath('data.0.net_revenue', '300.0000')->assertJsonPath('data.0.ingredient_cost', '180.0000')->assertJsonPath('data.0.food_cost_percent', '60.00');
        $this->report('&scope=filter&product_id='.$root.'&category_id='.$this->category)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.quantity', 3)->assertJsonPath('summary.net_revenue', '300.0000')->assertJsonPath('summary.ingredient_cost', '180.0000');
        $this->report('&scope=filter&product_id='.$this->product)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('financial_scope.sales_count', 0);
        $this->postJson('/api/v1/recipe-costs/items/'.$this->item, ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'revision' => 1, 'unit_cost' => null, 'currency' => 'COP', 'expected_timezone' => $this->owner->tenant()->firstOrFail()->timezone, 'effective_on' => '2000-01-01', 'source' => 'Fuente no disponible', 'reason' => 'Costo desconocido'])->assertCreated();
        $this->report()->assertOk()->assertJsonPath('data.0.net_revenue', '300.0000')->assertJsonPath('summary.net_revenue', '300.0000')->assertJsonPath('data.0.ingredient_margin', null)->assertJsonPath('summary.food_cost_percent', null);
    }

    public function test_pending_and_refunded_sales_are_excluded_and_page_summary_is_not_global(): void
    {
        $this->configure();
        $pending = $this->collect($this->order(), [], '10');
        $refunded = $this->collect($this->order());
        $revision = $this->scope(fn () => CashSession::findOrFail($this->cash)->revision);
        $this->postJson('/api/v1/sales/'.$refunded['id'].'/refund', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $this->cash, 'cash_revision' => $revision, 'sale_revision' => $refunded['revision'], 'reason' => 'Devolucion autorizada'])->assertOk();
        for ($i = 0; $i < 21; $i++) {
            $this->collect($this->order());
        }
        $this->report()->assertOk()->assertJsonPath('meta.total', 21)->assertJsonPath('context.sales_on_page', 20)->assertJsonPath('context.scope', 'page')->assertJsonPath('summary.net_revenue', '2420.0000')->assertJsonPath('data.0.quantity', 20);
        $this->report('&page=2')->assertOk()->assertJsonPath('context.sales_on_page', 1)->assertJsonPath('summary.net_revenue', '121.0000');
        $full = $this->report('&scope=filter')->assertOk()->assertJsonPath('context.scope', 'filter')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.quantity', 21)->assertJsonPath('summary.net_revenue', '2541.0000')->assertJsonPath('financial_scope.sales_count', 23)->assertJsonPath('financial_scope.eligible_sales', 21)->assertJsonPath('financial_scope.excluded_sales', 2)->assertJsonPath('financial_scope.refunded_sales', 1)->assertJsonPath('financial_scope.pending_sales', 1)->assertJsonPath('financial_scope.refunded_amount', '121.0000')->assertJsonPath('financial_scope.paid_amount', '2672.0000')->assertJsonPath('financial_scope.net_paid_amount', '2551.0000')->assertJsonPath('financial_scope.balance_due', '111.0000')->json();
        $this->report('&scope=filter&page=2')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('summary.net_revenue', $full['summary']['net_revenue'])->assertJsonPath('financial_scope.net_paid_amount', $full['financial_scope']['net_paid_amount']);
        $this->assertCount(2, $full['exclusions']);
        $this->assertContains($pending['id'], array_column($full['exclusions'], 'sale_id'));
        $this->assertContains($refunded['id'], array_column($full['exclusions'], 'sale_id'));
        $export = $this->report('&scope=filter&page=99&export=1')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('activity_rows.0.5', '21')->assertJsonPath('sections.0.rows.0.1', '2541.0000')->assertJsonCount(2, 'sections.2.rows')->assertJsonPath('summary', [])->json();
        $path = tempnam(sys_get_temp_dir(), 'profit-export-test-');
        try {
            file_put_contents($path, base64_decode($export['spreadsheet_base64'], true));
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('2541.0000', $xml);
            $this->assertStringContainsString('Ventas excluidas del margen estimado', $xml);
            $zip->close();
        } finally {
            unlink($path);
        }
        $this->report('&export=1')->assertUnprocessable();
    }

    public function test_zero_revenue_negative_margin_and_permissions_scopes(): void
    {
        $this->configure(['tip_enabled' => true, 'tip_tax_mode' => 'excluded']);
        $this->collect($this->order(), ['discount_amount' => '121', 'tip_amount' => '5']);
        $this->report()->assertOk()->assertJsonPath('data.0.net_revenue', '0.0000')->assertJsonPath('data.0.ingredient_margin', '-30.0000')->assertJsonPath('data.0.food_cost_percent', null);
        $this->report('&scope=filter')->assertOk()->assertJsonPath('summary.ingredient_margin', '-30.0000')->assertJsonPath('summary.food_cost_percent', null);
        $this->report('&scope=filter&export=1')->assertOk()->assertJsonPath('activity_rows.0.11', 'No disponible')->assertJsonPath('sections.0.rows.0.4', 'No disponible');
        $this->getJson('/api/v1/recipe-costs/profitability?branch_id='.$this->branch.'&from=2026-01-01&to=2026-11-30')->assertUnprocessable();
        $other = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'profit-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($other);
        $this->report()->assertNotFound();
        $this->report('&scope=filter')->assertNotFound();
        $this->report('&scope=filter&export=1')->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->report()->assertNotFound();
        $this->report('&scope=filter')->assertNotFound();
        $this->owner->all_branches = true;
        $this->owner->save();
        $role = $this->scope(fn () => Role::create(['name' => 'Costos sin ventas', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['recipes.view', 'catalog.costs', 'orders.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->report()->assertForbidden();
        $this->report('&scope=filter')->assertForbidden();
        $this->report('&scope=filter&export=1')->assertForbidden();
        $role->permissions()->detach();
        $role->permissions()->attach(Permission::whereIn('key', ['recipes.view', 'orders.view', 'sales.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->actingAs($this->owner->fresh());
        $this->report()->assertForbidden();
    }

    public function test_exclusive_global_tax_and_cost_above_income_keep_negative_margin(): void
    {
        $this->configure(['tax_mode' => 'exclusive', 'tax_rate' => '10', 'tip_enabled' => true, 'tip_tax_mode' => 'excluded']);
        $this->collect($this->order(), ['discount_amount' => '21', 'tip_amount' => '10']);
        $this->report()->assertOk()->assertJsonPath('summary.net_revenue', '100.0000')->assertJsonPath('summary.food_cost_percent', '30.00');
        $this->postJson('/api/v1/recipe-costs/items/'.$this->item, ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'revision' => 1, 'unit_cost' => '30000', 'currency' => 'COP', 'expected_timezone' => $this->owner->tenant()->firstOrFail()->timezone, 'effective_on' => '2000-01-01', 'source' => 'Compra documentada', 'reason' => 'Costo revisado'])->assertCreated();
        $this->report('&sort=margin_asc')->assertOk()->assertJsonPath('summary.ingredient_margin', '-200.0000')->assertJsonPath('summary.food_cost_percent', '300.00')->assertJsonPath('summary.ingredient_margin_percent', '-200.00');
    }

    public function test_global_inclusive_tip_allocation_preserves_persisted_base_cent(): void
    {
        $this->configure(['tax_mode' => 'inclusive', 'tax_rate' => '19', 'tip_enabled' => true, 'tip_tax_mode' => 'included']);
        $product = $this->product('Menu', 'MENU', '110');
        $sale = $this->collect($this->order([], [['product_id' => $product, 'quantity' => 1, 'product_revision' => 1, 'expected_unit_price' => '110']]), ['discount_amount' => '10', 'tip_amount' => '10']);
        $this->assertSame('92.4400', $sale['taxable_base']);
        $this->report()->assertOk()->assertJsonPath('summary.net_revenue', '84.0400');
        $this->assertSame('84.0300', IncludedTax::extract('100', '19')['base']);
    }
}
