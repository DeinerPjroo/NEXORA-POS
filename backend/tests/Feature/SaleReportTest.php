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
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SaleReportTest extends TestCase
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

        return '/api/v1/finance/sales/report?from='.$date.'&to='.$date;
    }

    public function test_sale_is_counted_once_despite_multiple_payments_and_refunds_and_exports_exactly(): void
    {
        $w = $this->work();
        $audit = DB::table('audit_logs')->count();
        $r = $this->getJson($this->url())->assertOk()->assertJsonPath('count', 1)->assertJsonPath('summary.0.total', '100.0100')->assertJsonPath('summary.0.paid_amount', '100.0100')->assertJsonPath('summary.0.refunded_amount', '30.0100')->assertJsonPath('summary.0.net_paid_amount', '70.0000')->assertJsonPath('summary.0.balance_due', '0.0000')->json();
        $this->assertCount(1, $r['sale_rows']);
        $this->assertSame(['100.0100', '100.0100', '30.0100', '70.0000', '0.0000', '0.0000', '70.0000'], array_slice($r['sale_rows'][0], -7));
        $file = tempnam(sys_get_temp_dir(), 'sale-report-');
        file_put_contents($file, base64_decode($r['spreadsheet_base64'], true));
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($file));
            $this->assertStringContainsString('name="Ventas"', $zip->getFromName('xl/workbook.xml'));
            $this->assertStringNotContainsString('<f>', $zip->getFromName('xl/worksheets/sheet1.xml'));
            $zip->close();
        } finally {
            unlink($file);
        }
        $this->assertDatabaseCount('audit_logs', $audit);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payments', 2);
        $this->getJson($this->url().'&channel=takeaway')->assertOk()->assertJsonPath('count', 1);
        $this->getJson($this->url().'&channel=delivery')->assertOk()->assertJsonPath('count', 0);
    }

    public function test_pending_balance_and_cancelled_unpaid_balance_stay_separate(): void
    {
        $w = $this->work();
        $product = app(TenantContext::class)->run($w['owner']->tenant_id, fn () => Product::firstOrFail());
        $order = $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $w['branch'], 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $product->id, 'product_revision' => $product->revision, 'expected_unit_price' => '100.01', 'quantity' => 1]]])->assertCreated()->json('data');
        $rev = fn () => app(TenantContext::class)->run($w['owner']->tenant_id, fn () => CashSession::findOrFail($w['session']['id'])->revision);
        $sale = $this->postJson('/api/v1/orders/'.$order['id'].'/collect', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $w['session']['id'], 'cash_revision' => $rev(), 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '0', 'payment_amount' => '40', 'expected_total' => '100.01', 'received_amount' => '40'])->assertCreated()->json('data');
        $this->getJson($this->url())->assertOk()->assertJsonPath('count', 2)->assertJsonPath('summary.0.total', '200.0200')->assertJsonPath('summary.0.paid_amount', '140.0100')->assertJsonPath('summary.0.balance_due', '60.0100');
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $w['session']['id'], 'cash_revision' => $rev(), 'sale_revision' => $sale['revision'], 'reason' => 'Cerrar saldo no cobrado'])->assertOk();
        $this->getJson($this->url())->assertOk()->assertJsonPath('summary.0.balance_due', '0.0000')->assertJsonPath('summary.0.cancelled_balance', '60.0100')->assertJsonPath('summary.0.net_paid_amount', '70.0000');
    }

    public function test_dates_scopes_and_permission_fail_closed(): void
    {
        $a = $this->work();
        $other = $this->work('sale-report-other@example.test');
        $this->getJson($this->url())->assertOk()->assertJsonPath('count', 1);
        $this->getJson($this->url().'&branch_id='.$a['branch'])->assertUnprocessable();
        $this->getJson('/api/v1/finance/sales/report?from=2020-01-01&to=2022-01-01')->assertUnprocessable();
        $other['owner']->all_branches = false;
        $other['owner']->save();
        $this->actingAs($other['owner']->fresh());
        $this->getJson($this->url())->assertOk()->assertJsonPath('count', 0);
        $role = app(TenantContext::class)->run($other['owner']->tenant_id, fn () => Role::create(['name' => 'Sin ventas', 'is_owner' => false]));
        $other['owner']->role_id = $role->id;
        $other['owner']->save();
        $this->actingAs($other['owner']->fresh());
        $this->getJson($this->url())->assertForbidden();
    }

    public function test_employee_report_uses_original_sale_actor_not_order_or_later_payment_actor(): void
    {
        $w = $this->work();
        $actor = $w['owner'];
        $other = $this->work('employee-report-other@example.test');
        $worker = $actor->replicate(['email']);
        $worker->email = 'order-taker@example.test';
        $worker->name = 'Otro operador';
        $worker->save();
        // Historical fixtures isolate attribution from order and later payment actors.
        DB::table('orders')->where('id', $w['sale']['order_id'])->update(['created_by' => $worker->id]);
        DB::table('payments')->where('sale_id', $w['sale']['id'])->update(['actor_id' => $worker->id]);
        $this->actingAs($actor);
        $audit = DB::table('audit_logs')->count();
        $before = $this->getJson($this->url().'&group_by=employee')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('sale_rows.0.0', (string) $actor->id)->assertJsonPath('sale_rows.0.3', '1')->assertJsonPath('sale_rows.0.4', '100.0100')->assertJsonPath('sale_rows.0.5', '100.0100')->assertJsonPath('sale_rows.0.6', '30.0100')->assertJsonPath('sale_rows.0.7', '70.0000')->json();
        $this->assertStringContainsString('no por mesero', $before['notes']);
        // A current rename affects only the explicitly labelled current display name.
        DB::table('users')->where('id', $actor->id)->update(['name' => '=Nombre actual']);
        $this->getJson($this->url().'&group_by=employee')->assertOk()->assertJsonPath('sale_rows.0.1', '=Nombre actual');
        $this->assertDatabaseCount('audit_logs', $audit);
        $this->assertCount(1, $before['sale_rows']);
        $this->getJson($this->url().'&group_by=category')->assertUnprocessable();
        $this->getJson(str_replace('/sales/', '/products/', $this->url()).'&group_by=employee')->assertUnprocessable();
    }

    public function test_employee_report_groups_identity_and_currency_including_disabled_employees(): void
    {
        $w = $this->work();
        $actor = $w['owner'];
        $worker = $actor->replicate(['email']);
        $worker->email = 'inactive-report@example.test';
        $worker->name = 'Empleado archivado';
        $worker->is_active = false;
        $worker->save();
        $source = DB::table('sales')->where('id', $w['sale']['id'])->first();
        $clone = (array) $source;
        unset($clone['id']);
        $order = (array) DB::table('orders')->where('id', $clone['order_id'])->first();
        unset($order['id']);
        $order['public_id'] = (string) Str::uuid();
        $clone['order_id'] = DB::table('orders')->insertGetId($order);
        $clone['receipt_number'] = 200;
        $clone['created_by'] = $worker->id;
        $clone['currency'] = 'USD';
        DB::table('sales')->insert($clone);
        $report = $this->getJson($this->url().'&group_by=employee')->assertOk()->assertJsonPath('count', 2)->json();
        $this->assertCount(2, $report['sale_rows']);
        $groups = collect($report['sale_rows'])->keyBy(0);
        $this->assertSame('COP', $groups[$actor->id][2]);
        $this->assertSame('USD', $groups[$worker->id][2]);
        $this->assertSame('Empleado archivado', $groups[$worker->id][1]);
        $this->assertSame('0.0000', $groups[$worker->id][5]);
        $this->assertSame('100.0100', $groups[$worker->id][8]);
        $file = tempnam(sys_get_temp_dir(), 'employee-report-');
        file_put_contents($file, base64_decode($report['spreadsheet_base64'], true));
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($file));
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('Empleado archivado', $xml);
            $this->assertStringNotContainsString('<f>', $xml);
            $zip->close();
        } finally {
            unlink($file);
        }
    }

    public function test_employee_report_requires_team_permission_and_preserves_branch_scope(): void
    {
        $w = $this->work();
        $actor = $w['owner'];
        $role = app(TenantContext::class)->run($actor->tenant_id, fn () => Role::create(['name' => 'Reportes sin equipo', 'is_owner' => false]));
        $role->permissions()->syncWithPivotValues(Permission::where('key', 'sales.view')->pluck('id'), ['tenant_id' => $actor->tenant_id]);
        $actor->role_id = $role->id;
        $actor->save();
        $this->actingAs($actor->fresh());
        $this->getJson($this->url())->assertOk();
        $this->getJson($this->url().'&group_by=employee')->assertForbidden();
        $role->permissions()->syncWithPivotValues(Permission::whereIn('key', ['sales.view', 'team.view'])->pluck('id'), ['tenant_id' => $actor->tenant_id]);
        $this->actingAs($actor->fresh());
        $this->getJson($this->url().'&group_by=employee')->assertOk()->assertJsonPath('count', 1);
        $actor->all_branches = false;
        $actor->save();
        $this->actingAs($actor->fresh());
        $this->getJson($this->url().'&group_by=employee')->assertOk()->assertJsonPath('count', 0)->assertJsonCount(0, 'sale_rows');
    }

    public function test_discount_report_filters_persisted_discounts_without_changing_other_sales(): void
    {
        $w = $this->work();
        $product = app(TenantContext::class)->run($w['owner']->tenant_id, fn () => Product::firstOrFail());
        $order = $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $w['branch'], 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $product->id, 'product_revision' => 1, 'expected_unit_price' => '100.01', 'quantity' => 1]]])->assertCreated()->json('data.id');
        $revision = DB::table('cash_sessions')->where('id', $w['session']['id'])->value('revision');
        $this->postJson('/api/v1/orders/'.$order.'/collect', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $w['session']['id'], 'cash_revision' => $revision, 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '10', 'discount_reason' => 'Descuento registrado', 'expected_total' => '90.01', 'received_amount' => '90.01'])->assertCreated();
        $this->getJson($this->url().'&discounts_only=1')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('summary.0.discount_amount', '10.0000')->assertJsonPath('summary.0.total', '90.0100')->assertJsonPath('sale_rows.0.13', '10.0000')->assertJsonPath('sale_rows.0.14', 'Descuento registrado');
        $this->getJson($this->url().'&discounts_only=1&group_by=employee')->assertOk()->assertJsonPath('sale_rows.0.11', '10.0000');
        $this->getJson($this->url())->assertOk()->assertJsonPath('count', 2)->assertJsonPath('summary.0.refunded_amount', '30.0100');
        $this->getJson($this->url().'&discounts_only=invalid')->assertUnprocessable();
    }

    // Prime historical fixtures only: runtime sales remain immutable.
    public function test_included_tax_is_reported_from_snapshot_without_adding_it_to_total_again(): void
    {
        $w = $this->work();
        app(TenantContext::class)->run($w['owner']->tenant_id, fn () => DB::table('sales')->where('tenant_id', $w['owner']->tenant_id)->where('id', $w['sale']['id'])->update(['tax_mode' => 'inclusive', 'taxable_base' => '84.0400', 'tax_amount' => '15.9700', 'calculation_version' => 2]));
        $this->getJson($this->url())->assertOk()->assertJsonPath('summary.0.total', '100.0100')->assertJsonPath('summary.0.tax_amount', '15.9700')->assertJsonPath('sale_rows.0.6', '100.0100');
    }

    public function test_sale_day_boundaries_use_fresh_company_timezone(): void
    {
        $w = $this->work();
        $zone = 'America/New_York';
        $set = function (string $date) use ($w, $zone) {
            app(TenantContext::class)->run($w['owner']->tenant_id, function () use ($w, $zone, $date) {
                $w['owner']->tenant()->update(['timezone' => $zone]);
                DB::table('sales')->where('tenant_id', $w['owner']->tenant_id)->where('id', $w['sale']['id'])->update(['created_at' => CarbonImmutable::parse($date, $zone)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')]);
            });
        };
        $url = '/api/v1/finance/sales/report?from=2030-01-15&to=2030-01-15';
        $set('2030-01-16 00:00:00');
        $this->getJson($url)->assertOk()->assertJsonPath('count', 0);
        $set('2030-01-15 23:59:59');
        $this->getJson($url)->assertOk()->assertJsonPath('count', 1)->assertJsonPath('timezone', $zone);
    }
}
