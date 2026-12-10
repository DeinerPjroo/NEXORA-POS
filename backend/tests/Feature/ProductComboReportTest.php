<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductComboReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
    }

    private function work(string $email = 'combo@example.test', string $price = '10.0001'): array
    {
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Oliva', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Ana', 'email' => $email, 'password' => 'SeguraNexora123']);
        $this->actingAs($owner);
        $category = $this->postJson('/api/v1/categories', ['name' => 'Carta', 'color' => '#8271FF', 'is_active' => true])->assertCreated()->json('id');
        $base = ['category_id' => $category, 'currency' => 'COP', 'is_active' => true, 'is_available' => true];
        $leaf = $this->postJson('/api/v1/products', [...$base, 'name' => 'Pollo', 'sku' => 'POLLO', 'sale_price' => '2'])->assertCreated()->json('data');
        $other = $this->postJson('/api/v1/products', [...$base, 'name' => 'Bebida', 'sku' => 'BEBIDA', 'sale_price' => '1'])->assertCreated()->json('data');
        $root = $this->postJson('/api/v1/products', [...$base, 'kind' => 'combo', 'name' => 'Combo almuerzo', 'sku' => 'COMBO', 'sale_price' => $price])->assertCreated()->json('data');
        $branch = app(TenantContext::class)->run($owner->tenant_id, fn () => Branch::firstOrFail()->id);
        $path = '/api/v1/products/'.$root['id'];

        return compact('owner', 'category', 'base', 'leaf', 'other', 'root', 'branch', 'path');
    }

    private function add(array $work, array $leaf, int $revision, int $units = 1): array
    {
        return $this->postJson($work['path'].'/combo-components', ['idempotency_key' => (string) Str::uuid(), 'product_revision' => $revision, 'currency' => 'COP', 'component_product_id' => $leaf['id'], 'component_product_revision' => $leaf['revision'], 'units' => $units, 'position' => $revision, 'is_active' => true])->assertCreated()->json('data');
    }

    private function setupCombo(array $work, string $mode = 'proportional'): array
    {
        $first = $this->add($work, $work['leaf'], 1);
        $second = $this->add($work, $work['other'], 2);
        $this->putJson($work['path'].'/combo-settings', ['idempotency_key' => (string) Str::uuid(), 'product_revision' => 3, 'currency' => 'COP', 'allocation_mode' => $mode])->assertOk();

        return ['branch_id' => $work['branch'], 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['kind' => 'combo', 'product_id' => $work['root']['id'], 'quantity' => 2, 'notes' => 'Compartir', 'components' => [['component_id' => $first['id'], 'unit_index' => 0, 'notes' => 'Bien dorado'], ['component_id' => $second['id'], 'unit_index' => 0]]]]];
    }

    private function confirm(array $input, array $preview): array
    {
        $line = $preview['items'][0];
        $components = array_map(fn ($part) => array_intersect_key($part, array_flip(['component_id', 'unit_index', 'product_revision', 'expected_tax_revision', 'notes', 'modifiers'])), $line['components']);

        return [...$input, 'idempotency_key' => (string) Str::uuid(), 'items' => [[...$input['items'][0], 'product_revision' => $line['product_revision'], 'expected_unit_price' => $line['expected_unit_price'], 'components' => $components]]];
    }

    public function test_combo_header_quantities_and_component_revenue_are_not_counted_twice(): void
    {
        $w = $this->work('product-combo-report@example.test', '10');
        $input = $this->setupCombo($w);
        $preview = $this->postJson('/api/v1/orders/preview', $input)->assertOk()->json('data');
        $order = $this->postJson('/api/v1/orders', $this->confirm($input, $preview))->assertCreated()->json('data');
        $this->putJson('/api/v1/sales/settings', ['revision' => 1, 'confirmed' => true, 'tax_mode' => 'none', 'tax_name' => 'Prueba', 'tax_rate' => '0'])->assertOk();
        $reg = $this->getJson('/api/v1/cash/registers')->assertOk()->json('data.0.id');
        $cash = $this->postJson('/api/v1/cash/registers/'.$reg.'/open', ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '0', 'currency' => 'COP'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/orders/'.$order['id'].'/collect', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $cash, 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '0', 'expected_total' => '20', 'received_amount' => '20'])->assertCreated();
        $this->assertSame($w['category'], $order['combos'][0]['snapshot']['price_context']['catalog_category']['id']);
        $date = now('America/Bogota')->toDateString();
        $this->getJson('/api/v1/finance/products/report?from='.$date.'&to='.$date)->assertOk()->assertJsonPath('count', 1)->assertJsonPath('product_rows.0.3', 'Combo')->assertJsonPath('product_rows.0.5', '2')->assertJsonPath('product_rows.0.7', '20.0000')->assertJsonPath('summary.0.product_net_amount', '20.0000');
        $this->getJson('/api/v1/finance/products/report?from='.$date.'&to='.$date.'&group_by=category')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('product_rows.0.0', 'Carta')->assertJsonPath('product_rows.0.3', '2')->assertJsonPath('product_rows.0.5', '20.0000');
    }
}
