<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\SaleCommissionSnapshot;
use App\Models\SalesSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommissionEstimateTest extends TestCase
{
    use RefreshDatabase;

    private $owner;

    private int $branch;

    private int $category;

    private int $product;

    private int $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));
        PermissionCatalog::seed();
        $this->owner = app(RegisterCompany::class)->execute(['company_name' => 'Margenes', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'profit@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->category = $this->postJson('/api/v1/categories', ['name' => 'Carta', 'color' => '#7258df', 'is_active' => true])->assertCreated()->json('id');
        $this->branch = $this->scope(fn () => Branch::firstOrFail()->id);
        $this->product = $this->product('Pizza', 'PIZZA', '121');
        $register = $this->getJson('/api/v1/cash/registers')->assertOk()->json('data.0.id');
        $this->cash = $this->postJson('/api/v1/cash/registers/'.$register.'/open', ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '1000', 'currency' => 'COP'])->assertCreated()->json('data.id');
    }

    private function scope(callable $callback)
    {
        return app(TenantContext::class)->run($this->owner->tenant_id, $callback);
    }

    private function product(string $name, string $sku, string $price = '121'): int
    {
        $id = $this->postJson('/api/v1/products', ['name' => $name, 'sku' => $sku, 'sale_price' => $price, 'currency' => 'COP', 'category_id' => $this->category, 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');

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

    private function policy(array $extra = []): void
    {
        $this->postJson('/api/v1/commission-policies', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'revision' => 0, 'currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'is_enabled' => true, 'percentage' => '5', 'basis' => 'product_net_ex_tax', 'attribution' => 'order_creator', 'reason' => 'Regla autorizada', ...$extra])->assertCreated();
        $this->travel(2)->minutes();
    }

    private function report()
    {
        return $this->getJson('/api/v1/commission-estimates?'.http_build_query(['branch_id' => $this->branch, 'from' => '2026-12-03', 'to' => '2026-12-03', 'expected_timezone' => 'America/Bogota', 'currency' => 'COP']));
    }

    public function test_real_sale_freezes_net_base_rate_and_employee_without_repricing(): void
    {
        $this->policy();
        $this->configure(['tax_mode' => 'inclusive', 'tax_rate' => '10', 'tip_enabled' => true, 'tip_tax_mode' => 'included']);
        $sale = $this->collect($this->order(), ['discount_amount' => '11', 'tip_amount' => '11']);
        $this->assertArrayNotHasKey('commission_snapshot', $sale);
        $this->report()->assertOk()->assertJsonPath('summary.commission_amount', '5.0000')->assertJsonPath('summary.base_amount', '100.0000')->assertJsonPath('data.0.employee_name', 'Admin');
        $this->owner->name = 'Nombre nuevo';
        $this->owner->save();
        $this->policy(['revision' => 1, 'percentage' => '10']);
        $this->report()->assertOk()->assertJsonPath('data.0.percentage', '5.0000')->assertJsonPath('data.0.employee_name', 'Admin')->assertJsonPath('summary.commission_amount', '5.0000');
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_commission_snapshots', 1);
    }

    public function test_no_rule_partial_and_refund_are_explicitly_excluded(): void
    {
        $this->configure();
        $this->collect($this->order());
        $this->report()->assertOk()->assertJsonPath('data.0.status', 'no_policy');
        $this->policy();
        $this->collect($this->order(), [], '10');
        $refunded = $this->collect($this->order());
        $revision = $this->scope(fn () => CashSession::findOrFail($this->cash)->revision);
        $this->postJson('/api/v1/sales/'.$refunded['id'].'/refund', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $this->cash, 'cash_revision' => $revision, 'sale_revision' => $refunded['revision'], 'reason' => 'Devolucion autorizada'])->assertOk();
        $this->report()->assertOk()->assertJsonPath('data.0.status', 'refunded')->assertJsonPath('data.1.status', 'pending_payment')->assertJsonPath('data.2.status', 'no_policy')->assertJsonPath('summary.commission_amount', '0.0000')->assertJsonPath('summary.excluded_sales', 3);
    }

    public function test_initial_waiter_never_falls_back_to_creator_for_takeaway(): void
    {
        $this->configure();
        $this->policy(['attribution' => 'initial_waiter']);
        $this->collect($this->order());
        $this->report()->assertOk()->assertJsonPath('data.0.status', 'missing_employee')->assertJsonPath('data.0.employee_id', null);
    }

    public function test_snapshot_failure_rolls_back_payment_cash_and_sequence_and_retry_is_exact(): void
    {
        $this->configure();
        $this->policy();
        $order = $this->order();
        $cash = $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes());
        $settings = $this->scope(fn () => SalesSetting::firstOrFail()->getAttributes());
        $body = ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $this->cash, 'cash_revision' => $cash['revision'], 'order_revision' => $order['revision'], 'settings_revision' => $settings['revision'], 'discount_amount' => '0', 'expected_total' => '121', 'received_amount' => '121'];
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'employee.commission.captured') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $url = '/api/v1/orders/'.$order['id'].'/collect';
        $this->postJson($url, $body)->assertServerError();
        foreach (['sales', 'payments', 'sale_commission_snapshots'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame($cash, $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes()));
        $this->assertSame($settings, $this->scope(fn () => SalesSetting::firstOrFail()->getAttributes()));
        $fail = false;
        $sale = $this->postJson($url, $body)->assertCreated()->json('data.id');
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.id', $sale);
        foreach (['sales', 'payments', 'sale_commission_snapshots'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        $this->scope(function () {
            $this->expectException(\LogicException::class);
            SaleCommissionSnapshot::firstOrFail()->update(['percentage' => '99']);
        });
    }

    public function test_report_rejects_other_tenant_branch_and_missing_permissions(): void
    {
        $other = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'commission-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($other);
        $this->report()->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->report()->assertNotFound();
        $this->owner->all_branches = true;
        $role = $this->scope(fn () => Role::create(['name' => 'Sin comisiones', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['team.view', 'orders.view', 'sales.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->report()->assertForbidden();
    }
}
