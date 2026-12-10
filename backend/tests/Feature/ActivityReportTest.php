<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ActivityReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->withHeader('Origin', 'http://127.0.0.1:5174');
    }

    private function work(string $email = 'activity@example.test'): array
    {
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Actividad', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Ana', 'email' => $email, 'password' => 'SeguraNexora123']);
        $this->actingAs($owner);
        $branch = app(TenantContext::class)->run($owner->tenant_id, fn () => Branch::firstOrFail()->id);
        $register = $this->getJson('/api/v1/cash/registers')->json('data.0.id');
        $session = $this->postJson('/api/v1/cash/registers/'.$register.'/open', ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '100', 'currency' => 'COP'])->assertCreated()->json('data.id');
        $expense = $this->postJson('/api/v1/cash/sessions/'.$session.'/movements', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'type' => 'expense', 'amount' => '25.01', 'reason' => '=Motivo literal'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/cash/sessions/'.$session.'/movements', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'type' => 'income', 'amount' => '5', 'reason' => 'Ingreso excluido'])->assertCreated();
        $category = $this->postJson('/api/v1/categories', ['name' => 'Menu', 'color' => '#8271FF', 'is_active' => true])->assertCreated()->json('id');
        $product = $this->postJson('/api/v1/products', ['name' => 'Pizza', 'sku' => 'PIZZA', 'category_id' => $category, 'sale_price' => '10', 'currency' => 'COP', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $order = $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $product, 'product_revision' => 1, 'expected_unit_price' => '10', 'quantity' => 1]]])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/orders/'.$order.'/status', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'status' => 'cancelled', 'reason' => '<script>motivo literal</script>'])->assertOk();

        return compact('owner', 'branch', 'session', 'expense', 'order');
    }

    private function url(string $kind): string
    {
        $date = now('America/Bogota')->toDateString();

        return '/api/v1/finance/'.$kind.'/report?from='.$date.'&to='.$date;
    }

    public function test_expenses_are_actual_outflows_in_closed_sessions_not_accounting_costs(): void
    {
        $w = $this->work();
        $this->postJson('/api/v1/cash/sessions/'.$w['session'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 3, 'counted_amount' => '79.99'])->assertOk();
        $before = DB::table('cash_sessions')->where('id', $w['session'])->first();
        $audit = DB::table('audit_logs')->count();
        $r = $this->getJson($this->url('expenses'))->assertOk()->assertJsonPath('count', 1)->assertJsonPath('summary.0.expense_amount', '25.0100')->assertJsonPath('activity_rows.0.6', '25.0100')->assertJsonPath('activity_rows.0.7', '=Motivo literal')->json();
        $this->assertStringContainsString('No equivale a gasto contable', $r['notes']);
        $this->assertSame($before->expected_amount, DB::table('cash_sessions')->where('id', $w['session'])->value('expected_amount'));
        $this->assertDatabaseCount('audit_logs', $audit);
        $this->assertDatabaseCount('cash_movements', 2);
        $path = tempnam(sys_get_temp_dir(), 'activity-');
        file_put_contents($path, base64_decode($r['spreadsheet_base64'], true));
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            $this->assertStringContainsString('name="Egresos"', $zip->getFromName('xl/workbook.xml'));
            $this->assertStringContainsString('=Motivo literal', $zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertStringNotContainsString('<f>', $zip->getFromName('xl/worksheets/sheet1.xml'));
            $zip->close();
        } finally {
            unlink($path);
        }
    }

    public function test_cancellations_are_dated_events_not_order_creation_or_refunds(): void
    {
        $w = $this->work();
        DB::table('orders')->where('id', $w['order'])->update(['created_at' => '2020-01-01 00:00:00']);
        $this->getJson($this->url('cancellations'))->assertOk()->assertJsonPath('count', 1)->assertJsonPath('activity_rows.0.1', (string) $w['order'])->assertJsonPath('activity_rows.0.6', '<script>motivo literal</script>')->assertJsonCount(0, 'summary');
        $this->getJson($this->url('cancellations').'&channel=delivery')->assertOk()->assertJsonPath('count', 0);
        DB::table('order_events')->where('order_id', $w['order'])->update(['created_at' => '2020-01-01 00:00:00']);
        $this->getJson($this->url('cancellations'))->assertOk()->assertJsonPath('count', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_activity_reports_enforce_permissions_tenant_branch_and_dates(): void
    {
        $a = $this->work();
        $b = $this->work('activity-other@example.test');
        foreach (['expenses', 'cancellations'] as $kind) {
            $this->getJson($this->url($kind))->assertOk()->assertJsonPath('count', 1);
            $this->getJson($this->url($kind).'&branch_id='.$a['branch'])->assertUnprocessable();
            $this->getJson('/api/v1/finance/'.$kind.'/report?from=2020-01-01&to=2022-01-01')->assertUnprocessable();
        }
        $role = app(TenantContext::class)->run($b['owner']->tenant_id, fn () => Role::create(['name' => 'Solo pedidos', 'is_owner' => false]));
        $role->permissions()->attach(Permission::where('key', 'orders.view')->pluck('id'), ['tenant_id' => $b['owner']->tenant_id]);
        $b['owner']->role_id = $role->id;
        $b['owner']->save();
        $this->actingAs($b['owner']->fresh());
        $this->getJson($this->url('expenses'))->assertForbidden();
        $this->getJson($this->url('cancellations'))->assertOk();
        $role->permissions()->syncWithPivotValues(Permission::where('key', 'cash.view')->pluck('id'), ['tenant_id' => $b['owner']->tenant_id]);
        $this->actingAs($b['owner']->fresh());
        $this->getJson($this->url('cancellations'))->assertForbidden();
        $b['owner']->all_branches = false;
        $b['owner']->save();
        $this->actingAs($b['owner']->fresh());
        $this->getJson($this->url('expenses'))->assertOk()->assertJsonPath('count', 0);
    }

    public function test_expense_totals_cover_all_rows_and_separate_currencies_and_day_boundaries(): void
    {
        $w = $this->work();
        $source = (array) DB::table('cash_movements')->where('id', $w['expense'])->first();
        unset($source['id']);
        for ($i = 0; $i < 22; $i++) {
            DB::table('cash_movements')->insert([...$source, 'amount' => '0.0100']);
        }
        $session = (array) DB::table('cash_sessions')->where('id', $w['session'])->first();
        unset($session['id']);
        $session['currency'] = 'USD';
        $session['status'] = 'closed';
        $usd = DB::table('cash_sessions')->insertGetId($session);
        DB::table('cash_movements')->insert([...$source, 'cash_session_id' => $usd, 'amount' => '2.3400']);
        $r = $this->getJson($this->url('expenses'))->assertOk()->assertJsonPath('count', 24)->json();
        $summary = collect($r['summary'])->keyBy('currency');
        $this->assertSame('25.2300', $summary['COP']['expense_amount']);
        $this->assertSame('2.3400', $summary['USD']['expense_amount']);
        // Technical cap rejects the complete filter instead of silently truncating.
        DB::table('cash_movements')->insert(array_fill(0, 5000, $source));
        $this->getJson($this->url('expenses'))->assertUnprocessable();
    }

    public function test_event_and_movement_day_boundaries_follow_fresh_company_timezone(): void
    {
        $w = $this->work();
        DB::table('tenants')->where('id', $w['owner']->tenant_id)->update(['timezone' => 'America/New_York']);
        $stamp = CarbonImmutable::parse('2030-01-16 00:00:00', 'America/New_York')->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        DB::table('cash_movements')->where('id', $w['expense'])->update(['created_at' => $stamp]);
        DB::table('order_events')->where('order_id', $w['order'])->update(['created_at' => $stamp]);
        foreach (['expenses', 'cancellations'] as $kind) {
            $this->getJson('/api/v1/finance/'.$kind.'/report?from=2030-01-15&to=2030-01-15')->assertOk()->assertJsonPath('count', 0);
            $this->getJson('/api/v1/finance/'.$kind.'/report?from=2030-01-16&to=2030-01-16')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('timezone', 'America/New_York');
        }
    }
}
