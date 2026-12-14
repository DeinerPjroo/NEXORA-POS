<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentReportTest extends TestCase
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

        return '/api/v1/finance/payments/report?from='.$date.'&to='.$date;
    }

    public function test_reconciliation_sections_keep_observed_amounts_separate_from_current_money(): void
    {
        $w = $this->work();
        $payment = $w['sale']['payments'][1];
        $this->postJson('/api/v1/finance/payments/'.$payment['id'].'/reviews', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $w['sale']['revision'], 'review_revision' => 0, 'expected_net_amount' => '40', 'status' => 'difference', 'observed_amount' => '39', 'reference' => 'REPORT-MANUAL', 'notes' => 'Diferencia declarada en soporte', 'review_confirmed' => true])->assertCreated();
        $audit = DB::table('audit_logs')->count();
        $this->getJson($this->url().'&method_kind=non_cash')->assertOk()->assertJsonPath('count', 1)
            ->assertJsonPath('sections.0.rows.0.3', 'Registro directo del operador')->assertJsonPath('sections.0.rows.0.4', 'Sin comprobante')
            ->assertJsonPath('sections.1.rows.0.1', 'difference')->assertJsonPath('sections.1.rows.0.3', '40.0000')->assertJsonPath('sections.1.rows.0.4', '39.0000')->assertJsonPath('sections.1.rows.0.5', '-1.0000')
            ->assertJsonPath('summary.0.net_paid_amount', '40.0000');
        $this->assertDatabaseCount('audit_logs', $audit);
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('sale_refunds', 2);
    }

    public function test_grouped_reports_use_all_filtered_payments_without_duplicating_sale_totals(): void
    {
        $w = $this->work();
        $r = $this->getJson($this->url().'&group_by=method&per_page=1&page=2')->assertOk()->assertJsonCount(2, 'sections.2.rows')->assertJsonPath('summary.0.net_paid_amount', '70.0000')->json();
        $rows = $r['sections'][2]['rows'];
        $this->assertSame('70.0000', array_reduce($rows, fn ($sum, $row) => bcadd($sum, $row[6], 4), '0'));
        $this->getJson($this->url().'&group_by=employee&employee_name=Ana')->assertOk()->assertJsonCount(1, 'sections.2.rows')->assertJsonPath('sections.2.rows.0.2', '2')->assertJsonPath('sections.2.rows.0.3', '1')->assertJsonPath('sections.2.rows.0.6', '70.0000');
        $this->getJson($this->url().'&group_by=channel&channel=takeaway')->assertOk()->assertJsonPath('sections.2.rows.0.0', 'Recogida')->assertJsonPath('sections.2.rows.0.6', '70.0000');
        $this->getJson($this->url().'&group_by=branch&method_name=Transferencia')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('sections.2.rows.0.6', '40.0000');
        $this->getJson($this->url().'&group_by=instrument')->assertOk()->assertJsonPath('sections.2.rows.0.0', 'Sin instrumento registrado');
        $this->getJson($this->url())->assertOk()->assertJsonPath('sections.2.rows.0.4', '40.0000')->assertJsonPath('sections.2.rows.1.4', '60.0100');
        $insights = str_replace('/report?', '/insights?', $this->url());
        $this->getJson($insights.'&method_name=Transferencia')->assertOk()->assertJsonPath('data.patterns.rows.0.4', '0.0000')->assertJsonPath('data.patterns.rows.1.4', '60.0100')->assertJsonPath('data.summary.0.net_paid_amount', '40.0000');
        $role = DB::table('roles')->where('tenant_id', $w['owner']->tenant_id)->where('name', 'Encargado de inventario')->first();
        DB::table('role_permission')->insertOrIgnore(['tenant_id' => $w['owner']->tenant_id, 'role_id' => $role->id, 'permission_id' => DB::table('permissions')->where('key', 'sales.view')->value('id')]);
        $user = User::factory()->create(['tenant_id' => $w['owner']->tenant_id, 'role_id' => $role->id, 'all_branches' => true]);
        $this->actingAs($user);
        $this->getJson($this->url().'&group_by=employee')->assertForbidden();
        $this->getJson('/api/v1/finance/payments?employee_name=Ana')->assertForbidden();
    }

    public function test_report_read_and_export_permissions_are_independent_and_preserve_operational_history(): void
    {
        $w = $this->work();
        $role = DB::table('roles')->where('tenant_id', $w['owner']->tenant_id)->where('name', 'Encargado de inventario')->first();
        $grant = function ($key) use ($w, $role) {
            DB::table('role_permission')->insertOrIgnore(['tenant_id' => $w['owner']->tenant_id, 'role_id' => $role->id, 'permission_id' => DB::table('permissions')->where('key', $key)->value('id')]);
        };
        $grant('sales.view');
        $user = User::factory()->create(['tenant_id' => $w['owner']->tenant_id, 'role_id' => $role->id, 'all_branches' => true]);
        $this->actingAs($user);
        $insights = str_replace('/report?', '/insights?', $this->url());
        $this->getJson('/api/v1/finance/payments')->assertOk();
        $this->getJson($insights)->assertForbidden();
        $this->getJson($this->url())->assertForbidden();
        $grant('payments.reports.view');
        $this->actingAs($user->fresh());
        $this->getJson($insights)->assertOk()->assertJsonPath('data.count', 2)->assertJsonPath('data.summary.0.net_paid_amount', '70.0000')->assertJsonMissingPath('data.spreadsheet_base64');
        $this->getJson($this->url())->assertForbidden();
        $grant('payments.reports.export');
        $this->actingAs($user->fresh());
        $this->getJson($this->url())->assertOk();
        $this->getJson('/api/v1/finance/payments/insights')->assertUnprocessable();
    }

    public function test_cash_session_filter_is_preserved_in_report_and_rejects_revoked_branch(): void
    {
        $w = $this->work();
        $this->getJson($this->url().'&cash_session_id='.$w['session']['id'].'&method_kind=non_cash')
            ->assertOk()->assertJsonPath('count', 1)->assertJsonPath('filters.cash_session_id', (string) $w['session']['id'])
            ->assertJsonPath('summary.0.net_paid_amount', '40.0000');
        $role = DB::table('roles')->where('tenant_id', $w['owner']->tenant_id)->where('name', 'Encargado de inventario')->first();
        foreach (['sales.view', 'cash.view', 'payments.reports.view', 'payments.reports.export'] as $permission) {
            DB::table('role_permission')->insertOrIgnore(['tenant_id' => $w['owner']->tenant_id, 'role_id' => $role->id, 'permission_id' => DB::table('permissions')->where('key', $permission)->value('id')]);
        }
        $user = User::factory()->create(['tenant_id' => $w['owner']->tenant_id, 'role_id' => $role->id, 'all_branches' => false]);
        $this->actingAs($user);
        $this->getJson('/api/v1/finance/payments?cash_session_id='.$w['session']['id'])->assertNotFound();
        $this->getJson($this->url().'&cash_session_id='.$w['session']['id'])->assertNotFound();
    }

    public function test_full_filter_summary_and_xlsx_preserve_balances_and_literal_cells_without_writes(): void
    {
        $w = $this->work();
        $audit = DB::table('audit_logs')->count();
        app(TenantContext::class)->run($w['owner']->tenant_id, fn () => Payment::where('method_kind', 'non_cash')->update(['reference' => '=1+1 <& "']));
        $r = $this->getJson($this->url().'&page=2&per_page=1')->assertOk()->assertJsonPath('count', 2)->assertJsonPath('summary.0.applied_amount', '100.0100')->assertJsonPath('summary.0.refunded_amount', '30.0100')->assertJsonPath('summary.0.net_paid_amount', '70.0000')->json();
        $this->assertStringEndsWith('.xlsx', $r['file_name']);
        $this->assertSame('Oliva', $r['company_name']);
        $this->assertCount(12, $r['columns']);
        $this->assertCount(2, $r['payment_rows']);
        $this->assertSame(['60.0100', '20.0100', '40.0000'], array_slice($r['payment_rows'][0], -3));
        $this->assertSame('=1+1 <& "', $r['payment_rows'][0][7]);
        $file = tempnam(sys_get_temp_dir(), 'nexora-xlsx-test-');
        file_put_contents($file, base64_decode($r['spreadsheet_base64'], true));
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($file));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertNotFalse(simplexml_load_string($sheet));
            $this->assertStringNotContainsString('<f>', $sheet);
            $this->assertStringContainsString('=1+1 &lt;&amp;', $sheet);
            $this->assertStringContainsString('60.0100', $sheet);
            $doc = simplexml_load_string($sheet);
            $xmlRows = [];
            foreach ($doc->xpath('//*[local-name()="row"]') as $row) {
                $xmlRows[] = array_map(fn ($cell) => (string) $cell, $row->xpath('.//*[local-name()="t"]'));
            }
            $header = array_search($r['columns'], $xmlRows, true);
            $this->assertNotFalse($header);
            $this->assertSame($r['payment_rows'], array_slice($xmlRows, $header + 1));
            foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels'] as $part) {
                $this->assertNotFalse(simplexml_load_string($zip->getFromName($part)));
            }
            $zip->close();
        } finally {
            unlink($file);
        }
        $this->assertDatabaseCount('audit_logs', $audit);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('sale_refunds', 2);
        $this->getJson($this->url().'&method_kind=cash')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('summary.0.net_paid_amount', '30.0000');
    }

    public function test_dates_permissions_branch_and_tenant_remain_enforced(): void
    {
        $w = $this->work();
        $this->getJson('/api/v1/finance/payments/report')->assertUnprocessable();
        $this->getJson('/api/v1/finance/payments/report?from=2020-01-01&to=2022-01-01')->assertUnprocessable();
        $other = $this->work('other-report@example.test');
        $this->getJson($this->url())->assertOk()->assertJsonPath('count', 2);
        $this->getJson($this->url().'&branch_id='.$w['branch'])->assertUnprocessable();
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

    public function test_report_refuses_to_silently_truncate_more_than_two_thousand_payments(): void
    {
        $w = $this->work();
        app(TenantContext::class)->run($w['owner']->tenant_id, function () {
            $row = Payment::where('method_kind', 'non_cash')->firstOrFail()->getAttributes();
            unset($row['id']);
            foreach (array_chunk(array_fill(0, 1999, $row), 200) as $chunk) {
                DB::table('payments')->insert($chunk);
            }
        });
        $this->getJson($this->url())->assertUnprocessable();
        $this->assertDatabaseCount('payments', 2001);
    }
}
