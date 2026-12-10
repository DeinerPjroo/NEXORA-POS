<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductSoldReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
    }

    private function work(string $email = 'history@example.test'): array
    {
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Oliva', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Ana', 'email' => $email, 'password' => 'SeguraNexora123']);
        $this->actingAs($owner);
        [$branch, $product] = app(TenantContext::class)->run($owner->tenant_id, function () {
            $category = Category::create(['name' => 'Menú', 'color' => '#8271FF']);
            $product = Product::create(['name' => 'Menú', 'sku' => 'MENU', 'category_id' => $category->id, 'sale_price' => '100.01', 'is_active' => true, 'is_available' => true]);

            return [Branch::firstOrFail()->id, $product->id];
        });
        $order = $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $product, 'quantity' => 1, 'product_revision' => 1, 'expected_unit_price' => '100.01']]])->assertCreated()->json('data');
        $this->putJson('/api/v1/sales/settings', ['revision' => 1, 'confirmed' => true, 'tax_mode' => 'none', 'tax_name' => 'Prueba', 'tax_rate' => '0'])->assertOk();
        $register = $this->getJson('/api/v1/cash/registers')->json('data.0.id');
        $session = $this->postJson('/api/v1/cash/registers/'.$register.'/open', ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '1000', 'currency' => 'COP'])->assertCreated()->json('data');
        $cash = $this->getJson('/api/v1/payment-methods')->json('data.0');
        $bank = $this->postJson('/api/v1/payment-methods', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Transferencia original', 'code' => 'bank', 'kind' => 'non_cash', 'is_active' => true])->assertCreated()->json('data');
        $sale = $this->postJson('/api/v1/orders/'.$order['id'].'/collect', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $session['id'], 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '0', 'payment_amount' => '40', 'expected_total' => '100.01', 'received_amount' => '50'])->assertCreated()->json('data');
        $sale = $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $session['id'], 'cash_revision' => 2, 'sale_revision' => 2, 'expected_balance' => '60.01', 'payments' => [['payment_method_id' => $bank['id'], 'method_revision' => 1, 'amount' => '60.01', 'received_amount' => '60.01', 'reference' => 'REF%_!LITERAL']]])->assertOk()->json('data');
        $sale = $this->postJson('/api/v1/sales/'.$sale['id'].'/refunds', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $session['id'], 'cash_revision' => 3, 'sale_revision' => 3, 'expected_refundable' => '100.01', 'reason' => 'Devolución para historial', 'refunds' => [['payment_id' => $sale['payments'][0]['id'], 'amount' => '10'], ['payment_id' => $sale['payments'][1]['id'], 'amount' => '20.01', 'reference' => 'DEV-HIST']]])->assertOk()->json('data');

        return compact('owner', 'branch', 'session', 'sale', 'cash', 'bank');
    }

    private function url(): string
    {
        $date = now('America/Bogota')->toDateString();

        return '/api/v1/finance/products/report?from='.$date.'&to='.$date;
    }

    public function test_original_quantities_and_base_do_not_imply_refunded_units(): void
    {
        $w = $this->work();
        $audit = DB::table('audit_logs')->count();
        $r = $this->getJson($this->url())->assertOk()->assertJsonPath('count', 1)->assertJsonPath('sales_count', 1)->assertJsonPath('summary.0.product_net_amount', '100.0100')->assertJsonPath('summary.0.refunded_amount', '30.0100')->assertJsonPath('product_rows.0.5', '1')->assertJsonPath('product_rows.0.7', '100.0100')->assertJsonCount(1, 'refund_rows')->json();
        $this->assertSame('30.0100', $r['refund_rows'][0][3]);
        $this->assertStringContainsString('SIN', $r['notes']);
        $this->assertDatabaseCount('audit_logs', $audit);
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('sales', 1);
        $this->getJson($this->url().'&channel=delivery')->assertOk()->assertJsonPath('count', 0);
        $path = tempnam(sys_get_temp_dir(), 'product-xlsx-');
        file_put_contents($path, base64_decode($r['spreadsheet_base64'], true));
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            $this->assertStringContainsString('name="Productos"', $zip->getFromName('xl/workbook.xml'));
            $zip->close();
        } finally {
            unlink($path);
        }
    }

    public function test_category_snapshot_survives_rename_and_older_lines_are_not_backfilled(): void
    {
        $w = $this->work();
        $item = DB::table('order_items')->where('order_id', $w['sale']['order_id'])->first();
        $snapshot = json_decode($item->price_snapshot, true);
        $category = $snapshot['catalog_category'];
        $this->assertSame(1, $category['version']);
        DB::table('categories')->where('id', $category['id'])->update(['name' => 'Clasificacion posterior']);
        $report = $this->getJson($this->url().'&group_by=category')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('product_rows.0.0', $category['name'])->assertJsonPath('product_rows.0.1', (string) $category['id'])->assertJsonPath('product_rows.0.3', '1')->assertJsonPath('product_rows.0.5', '100.0100')->assertJsonPath('summary.0.refunded_amount', '30.0100')->json();
        $this->assertStringContainsString('no la clasificacion actual', $report['notes']);
        $audit = DB::table('audit_logs')->count();
        unset($snapshot['catalog_category']);
        DB::table('order_items')->where('id', $item->id)->update(['price_snapshot' => json_encode($snapshot)]);
        $this->getJson($this->url().'&group_by=category')->assertOk()->assertJsonPath('product_rows.0.0', 'Sin categoria historica registrada')->assertJsonPath('product_rows.0.1', 'No registrado')->assertJsonPath('product_rows.0.5', '100.0100');
        $this->assertDatabaseCount('audit_logs', $audit);
        $this->getJson($this->url().'&group_by=employee')->assertUnprocessable();
        $this->getJson($this->url().'&group_by=category&channel=delivery')->assertOk()->assertJsonPath('count', 0);
    }

    public function test_missing_revenue_snapshot_is_unknown_not_zero(): void
    {
        $w = $this->work();
        DB::table('sales')->where('id', $w['sale']['id'])->update(['tax_mode' => 'product', 'tax_breakdown' => null]);
        $this->getJson($this->url())->assertOk()->assertJsonPath('summary.0.product_net_amount', null)->assertJsonPath('product_rows.0.7', 'No disponible')->assertJsonPath('product_rows.0.5', '1');
    }

    public function test_company_branch_and_orders_permission_are_enforced(): void
    {
        $w = $this->work();
        $b = $this->work('other-product-report@example.test');
        $this->getJson($this->url())->assertOk()->assertJsonPath('sales_count', 1);
        $this->getJson($this->url().'&branch_id='.$w['branch'])->assertUnprocessable();
        $b['owner']->all_branches = false;
        $b['owner']->save();
        $this->actingAs($b['owner']->fresh());
        $this->getJson($this->url())->assertOk()->assertJsonPath('count', 0);
        $b['owner']->all_branches = true;
        $role = app(TenantContext::class)->run($b['owner']->tenant_id, fn () => Role::create(['name' => 'Ventas sin pedidos', 'is_owner' => false]));
        $role->permissions()->attach(Permission::where('key', 'sales.view')->pluck('id'), ['tenant_id' => $b['owner']->tenant_id]);
        $b['owner']->role_id = $role->id;
        $b['owner']->save();
        $this->actingAs($b['owner']->fresh());
        $this->getJson($this->url())->assertForbidden();
    }

    public function test_variants_keep_separate_quantities_and_historical_names_after_catalog_rename(): void
    {
        $w = $this->work();
        $product = app(TenantContext::class)->run($w['owner']->tenant_id, fn () => Product::firstOrFail());
        $variants = [];
        foreach (['Personal', 'Grande'] as $index => $name) {
            $variants[] = $this->postJson('/api/v1/products/'.$product->id.'/variants', ['product_revision' => 1 + $index, 'currency' => 'COP', 'name' => $name, 'sku' => 'VAR-'.$index, 'sale_price' => '10', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        }
        foreach ($variants as $variant) {
            $order = $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $w['branch'], 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $product->id, 'variant_id' => $variant, 'product_revision' => 3, 'expected_unit_price' => '10', 'quantity' => 2]]])->assertCreated()->json('data');
            $revision = app(TenantContext::class)->run($w['owner']->tenant_id, fn () => CashSession::findOrFail($w['session']['id'])->revision);
            $this->postJson('/api/v1/orders/'.$order['id'].'/collect', ['idempotency_key' => (string) Str::uuid(), 'order_revision' => 1, 'settings_revision' => 2, 'cash_session_id' => $w['session']['id'], 'cash_revision' => $revision, 'discount_amount' => '0', 'expected_total' => '20', 'received_amount' => '20'])->assertCreated();
        }
        DB::table('products')->where('id', $product->id)->update(['name' => 'Nombre posterior']);
        $r = $this->getJson($this->url())->assertOk()->assertJsonPath('count', 3)->assertJsonPath('sales_count', 3)->assertJsonPath('summary.0.product_net_amount', '140.0100')->json();
        $this->getJson($this->url().'&group_by=category')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('product_rows.0.3', '5')->assertJsonPath('product_rows.0.4', '3')->assertJsonPath('product_rows.0.5', '140.0100');
        $rows = array_values(array_filter($r['product_rows'], fn ($row) => $row[1] !== ''));
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame('2', $row[5]);
            $this->assertSame('20.0000', $row[7]);
            $this->assertNotSame('Nombre posterior', $row[0]);
        }
    }
}
