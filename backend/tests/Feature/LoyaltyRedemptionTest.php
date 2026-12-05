<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\SaleRefund;
use App\Models\SalesSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoyaltyRedemptionTest extends TestCase
{
    use RefreshDatabase;

    private $owner;

    private int $branch;

    private int $category;

    private int $product;

    private int $cash;

    private int $customer;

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
        $this->customer = $this->postJson('/api/v1/customers', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'name' => 'Laura', 'phone' => '3001234567'])->assertCreated()->json('data.id');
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

        return $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'channel' => 'delivery', 'delivery' => ['customer_id' => $this->customer, 'customer_revision' => 1, 'recipient_name' => 'Laura', 'phone' => '3001234567', 'address' => 'Calle 10 numero 20'], 'currency' => 'COP', 'items' => $lines ?? [['product_id' => $this->product, 'quantity' => 1, 'product_revision' => $product->revision, 'expected_unit_price' => $product->sale_price, ...($product->tax_profile_id ? ['expected_tax_revision' => 1] : [])]], ...$extra])->assertCreated()->json('data');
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
        $this->postJson('/api/v1/loyalty-policies', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'revision' => 0, 'currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'is_enabled' => true, 'step_amount' => '30', 'points_per_step' => 2, 'basis' => 'product_net_ex_tax', 'rounding' => 'floor_steps', 'reason' => 'Regla autorizada', ...$extra])->assertCreated();
        $this->travel(2)->minutes();
    }

    private function report()
    {
        return $this->getJson('/api/v1/customers/'.$this->customer.'/loyalty');
    }

    private function refund(array $sale, string $amount): array
    {
        $payment = $this->scope(fn () => Payment::where('sale_id', $sale['id'])->firstOrFail());

        return $this->postJson('/api/v1/sales/'.$sale['id'].'/refunds', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_refundable' => bcadd($sale['total'], '0', 2), 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'reason' => 'Devolucion autorizada', 'refunds' => [['payment_id' => $payment->id, 'amount' => $amount]]])->assertOk()->json('data');
    }

    private function seedPoints(): array
    {
        $this->configure();
        $this->policy(['redemption_enabled' => true, 'redemption_points' => '2', 'redemption_amount' => '10']);

        return $this->collect($this->order());
    }

    private function body(array $order, array $extra = []): array
    {
        $adjustments = ['discount_amount' => '0', 'loyalty_points' => '4', 'loyalty_policy_revision' => 1, 'expected_loyalty_balance' => '8', ...$extra];
        $quote = $this->getJson('/api/v1/orders/'.$order['id'].'/quote?'.http_build_query($adjustments))->assertOk()->json('data');

        return ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'order_revision' => $order['revision'], 'settings_revision' => $quote['settings_revision'], 'received_amount' => bcadd($quote['total'], '0', 2), 'expected_total' => bcadd($quote['total'], '0', 2), ...$adjustments];
    }

    public function test_real_redemption_is_immutable_replay_safe_and_returned_only_after_full_refund(): void
    {
        $this->seedPoints();
        $order = $this->order();
        $body = $this->body($order);
        $url = '/api/v1/orders/'.$order['id'].'/collect';
        $sale = $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.total', '101.0000')->assertJsonPath('data.discount_amount', '20.0000')->assertJsonPath('data.loyalty_redemption.points', '4')->json('data');
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.id', $sale['id']);
        $this->report()->assertOk()->assertJsonPath('balance', '10');
        $this->assertDatabaseCount('sales', 2);
        $this->assertDatabaseCount('payments', 2);
        $refunded = $this->refund($sale, '1');
        $this->report()->assertOk()->assertJsonPath('balance', '4');
        $this->assertDatabaseMissing('loyalty_entries', ['sale_id' => $sale['id'], 'kind' => 'redeem_return']);
        $this->policy(['revision' => 1, 'redemption_enabled' => true, 'redemption_points' => '100', 'redemption_amount' => '50']);
        $refund = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $refunded['revision'], 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'reason' => 'Cerrar devolucion completa'];
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', $refund)->assertOk();
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', $refund)->assertOk();
        $this->report()->assertOk()->assertJsonPath('balance', '8');
        $this->assertDatabaseHas('loyalty_entries', ['sale_id' => $sale['id'], 'kind' => 'redeem_return', 'points' => '4']);
        $this->assertSame('101.0000', $this->scope(fn () => SaleRefund::where('sale_id', $sale['id'])->get()->reduce(fn ($sum, $r) => bcadd($sum, $r->amount, 4), '0.0000')));
    }

    public function test_stale_balances_invalid_blocks_overdraw_and_mixed_discounts_never_create_a_sale(): void
    {
        $this->seedPoints();
        $order = $this->order();
        $body = $this->body($order);
        $url = '/api/v1/orders/'.$order['id'].'/collect';
        foreach ([['expected_loyalty_balance' => '7'], ['loyalty_policy_revision' => 999]] as $extra) {
            $this->postJson($url, [...$body, ...$extra])->assertConflict();
        }
        foreach ([['loyalty_points' => '3'], ['loyalty_points' => '10'], ['loyalty_points' => 4], ['loyalty_points' => '4.0'], ['discount_amount' => '1', 'discount_reason' => 'Otro descuento'], ['loyalty_discount' => '1']] as $extra) {
            $this->postJson($url, [...$body, ...$extra])->assertUnprocessable();
        }
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('loyalty_entries', 1);
        $this->report()->assertOk()->assertJsonPath('balance', '8');
    }

    public function test_redemption_can_operate_without_accrual_and_full_refund_of_partial_sale_restores_points(): void
    {
        $this->seedPoints();
        $this->policy(['revision' => 1, 'is_enabled' => false, 'redemption_enabled' => true, 'redemption_points' => '2', 'redemption_amount' => '10']);
        $order = $this->order();
        $body = $this->body($order, ['loyalty_policy_revision' => 2]);
        $sale = $this->postJson('/api/v1/orders/'.$order['id'].'/collect', [...$body, 'payment_amount' => '10', 'received_amount' => '10'])->assertCreated()->json('data');
        $this->report()->assertOk()->assertJsonPath('balance', '4');
        $this->assertDatabaseHas('sale_loyalty_snapshots', ['sale_id' => $sale['id'], 'status' => 'disabled', 'customer_id' => $this->customer]);
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'reason' => 'Cerrar venta con abono'])->assertOk()->assertJsonPath('data.cancelled_balance', '91.0000');
        $this->report()->assertOk()->assertJsonPath('balance', '8');
    }

    public function test_refunding_earned_points_after_they_were_spent_allows_negative_points_but_never_blocks_money_refund(): void
    {
        $seed = $this->seedPoints();
        $order = $this->order();
        $this->postJson('/api/v1/orders/'.$order['id'].'/collect', $this->body($order, ['loyalty_points' => '8']))->assertCreated();
        $this->postJson('/api/v1/sales/'.$seed['id'].'/refund', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $seed['revision'], 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'reason' => 'Devolver venta original'])->assertOk();
        $this->report()->assertOk()->assertJsonPath('balance', '-4');
        $next = $this->order();
        $this->getJson('/api/v1/orders/'.$next['id'].'/quote?'.http_build_query(['discount_amount' => '0', 'loyalty_points' => '2', 'loyalty_policy_revision' => 1, 'expected_loyalty_balance' => '-4']))->assertUnprocessable();
    }

    public function test_redemption_audit_failure_rolls_back_all_financial_and_point_effects_and_exact_retry_succeeds(): void
    {
        $this->seedPoints();
        $order = $this->order();
        $body = $this->body($order);
        $cash = $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes());
        $settings = $this->scope(fn () => SalesSetting::firstOrFail()->getAttributes());
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'customer.loyalty.redeem') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $url = '/api/v1/orders/'.$order['id'].'/collect';
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('loyalty_entries', 1);
        $this->assertSame($cash, $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes()));
        $this->assertSame($settings, $this->scope(fn () => SalesSetting::firstOrFail()->getAttributes()));
        $fail = false;
        $this->postJson($url, $body)->assertCreated();
        $this->postJson($url, $body)->assertCreated();
        $this->assertDatabaseCount('sales', 2);
    }

    public function test_redemption_uses_existing_included_and_additional_tax_calculations(): void
    {
        $this->seedPoints();
        foreach (['inclusive' => ['111.0000', '10.0900'], 'exclusive' => ['122.1000', '11.1000']] as $mode => [$total, $tax]) {
            $this->configure(['tax_mode' => $mode, 'tax_rate' => '10']);
            $balance = $this->report()->assertOk()->json('balance');
            $order = $this->order();
            $body = $this->body($order, ['loyalty_points' => '2', 'expected_loyalty_balance' => $balance]);
            $this->postJson('/api/v1/orders/'.$order['id'].'/collect', $body)->assertCreated()->assertJsonPath('data.total', $total)->assertJsonPath('data.tax_amount', $tax)->assertJsonPath('data.discount_amount', '10.0000');
        }
    }

    public function test_split_payments_spend_once_and_accrue_only_when_every_account_is_paid(): void
    {
        $this->seedPoints();
        $order = $this->order();
        $body = $this->body($order);
        $sale = $this->postJson('/api/v1/orders/'.$order['id'].'/collect', [...$body, 'split_count' => 2, 'account_number' => 1, 'received_amount' => '50.50'])->assertCreated()->json('data');
        $this->report()->assertOk()->assertJsonPath('balance', '4');
        $method = $this->scope(fn () => PaymentMethod::where('code', 'cash')->firstOrFail());
        $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '50.50', 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'payments' => [['payment_method_id' => $method->id, 'method_revision' => 1, 'account_id' => $sale['accounts'][1]['id'], 'amount' => '50.50', 'received_amount' => '50.50']]])->assertOk();
        $this->report()->assertOk()->assertJsonPath('balance', '10');
        $this->assertDatabaseCount('sales', 2);
        $this->assertDatabaseCount('sale_accounts', 2);
        $this->assertDatabaseCount('loyalty_entries', 3);
    }

    public function test_closing_unpaid_balance_after_refunding_all_abonos_restores_points_without_zero_cash_refund(): void
    {
        $this->seedPoints();
        $order = $this->order();
        $sale = $this->postJson('/api/v1/orders/'.$order['id'].'/collect', [...$this->body($order), 'payment_amount' => '10', 'received_amount' => '10'])->assertCreated()->json('data');
        $payment = $this->scope(fn () => Payment::where('sale_id', $sale['id'])->firstOrFail());
        $sale = $this->postJson('/api/v1/sales/'.$sale['id'].'/refunds', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_refundable' => '10', 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'reason' => 'Devolver abono', 'refunds' => [['payment_id' => $payment->id, 'amount' => '10']]])->assertOk()->json('data');
        $this->report()->assertOk()->assertJsonPath('balance', '4');
        $movements = DB::table('cash_movements')->count();
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'reason' => 'Cerrar saldo sin cobrar'])->assertOk()->assertJsonPath('data.cancelled_balance', '91.0000');
        $this->assertSame($movements, DB::table('cash_movements')->count());
        $this->report()->assertOk()->assertJsonPath('balance', '8');
    }

    public function test_return_point_audit_failure_rolls_back_money_and_exact_refund_retry(): void
    {
        $this->seedPoints();
        $order = $this->order();
        $sale = $this->postJson('/api/v1/orders/'.$order['id'].'/collect', $this->body($order))->assertCreated()->json('data');
        $cash = $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes());
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'customer.loyalty.redeem_return') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'cash_session_id' => $this->cash, 'cash_revision' => $cash['revision'], 'reason' => 'Devolucion completa'];
        $url = '/api/v1/sales/'.$sale['id'].'/refund';
        $this->postJson($url, $body)->assertServerError();
        $this->assertSame($cash, $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes()));
        $this->assertDatabaseCount('sale_refunds', 0);
        $this->report()->assertOk()->assertJsonPath('balance', '10');
        $fail = false;
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, $body)->assertOk();
        $this->report()->assertOk()->assertJsonPath('balance', '8');
        $this->assertDatabaseCount('sale_refunds', 1);
    }

    public function test_redemption_requires_all_permissions_even_when_replaying_and_branch_scope_remains_closed(): void
    {
        $this->seedPoints();
        $order = $this->order();
        $body = $this->body($order);
        $url = '/api/v1/orders/'.$order['id'].'/collect';
        $this->postJson($url, $body)->assertCreated();
        $originalRole = $this->owner->role_id;
        foreach (['loyalty.redeem', 'sales.discount', 'customers.view', 'orders.view'] as $denied) {
            $role = $this->scope(fn () => Role::create(['name' => 'Sin '.$denied, 'is_owner' => false]));
            $role->permissions()->attach(Permission::whereIn('key', array_diff(['sales.collect', 'sales.discount', 'customers.view', 'orders.view', 'loyalty.redeem'], [$denied]))->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
            $this->owner->role_id = $role->id;
            $this->owner->save();
            $this->actingAs($this->owner->fresh());
            $this->postJson($url, $body)->assertForbidden();
            $this->getJson('/api/v1/orders/'.$order['id'].'/loyalty-context')->assertForbidden();
        }
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->postJson($url, $body)->assertNotFound();
    }
}
