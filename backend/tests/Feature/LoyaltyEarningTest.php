<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\LoyaltyEntry;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoyaltyEarningTest extends TestCase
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

    public function test_net_product_base_and_original_rule_are_preserved_and_any_refund_reverses_once(): void
    {
        $this->policy();
        $this->configure(['tax_mode' => 'inclusive', 'tax_rate' => '10', 'tip_enabled' => true, 'tip_tax_mode' => 'included']);
        $sale = $this->collect($this->order(), ['discount_amount' => '11', 'tip_amount' => '11']);
        $this->assertArrayNotHasKey('loyalty_snapshot', $sale);
        $this->report()->assertOk()->assertJsonPath('balance', '6')->assertJsonCount(1, 'data')->assertJsonPath('data.0.points', '6');
        $this->assertDatabaseHas('sale_loyalty_snapshots', ['sale_id' => $sale['id'], 'base_amount' => '100.0000', 'potential_points' => '6', 'policy_revision' => 1]);
        $this->policy(['revision' => 1, 'step_amount' => '50']);
        $this->report()->assertOk()->assertJsonPath('balance', '6');
        $refunded = $this->refund($sale, '1');
        $this->report()->assertOk()->assertJsonPath('balance', '0')->assertJsonCount(2, 'data')->assertJsonPath('data.0.kind', 'reverse')->assertJsonPath('data.0.points', '6');
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'sale_revision' => $refunded['revision'], 'reason' => 'Cerrar devolucion'])->assertOk();
        $this->assertDatabaseCount('loyalty_entries', 2);
    }

    public function test_partial_payments_only_earn_when_settled_and_replay_does_not_duplicate_points(): void
    {
        $this->configure();
        $this->policy();
        $sale = $this->collect($this->order(), [], '10');
        $this->assertDatabaseCount('loyalty_entries', 0);
        $this->policy(['revision' => 1, 'is_enabled' => false]);
        $method = $this->scope(fn () => PaymentMethod::where('code', 'cash')->firstOrFail());
        $body = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '111', 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'payments' => [['payment_method_id' => $method->id, 'method_revision' => $method->revision, 'amount' => '111', 'received_amount' => '111']]];
        $url = '/api/v1/sales/'.$sale['id'].'/payments';
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, $body)->assertOk();
        $this->report()->assertOk()->assertJsonPath('balance', '8')->assertJsonCount(1, 'data');
        $this->assertDatabaseCount('payments', 2);
    }

    public function test_no_policy_unlinked_and_disabled_sales_never_receive_retroactive_points(): void
    {
        $this->configure();
        $sale = $this->collect($this->order());
        $this->policy();
        $this->collect($this->order(['delivery' => ['recipient_name' => 'Laura', 'phone' => '3001234567', 'address' => 'Calle 10 numero 20']]));
        $this->policy(['revision' => 1, 'is_enabled' => false]);
        $this->collect($this->order());
        $this->assertDatabaseHas('sale_loyalty_snapshots', ['sale_id' => $sale['id'], 'status' => 'no_policy']);
        $this->assertDatabaseHas('sale_loyalty_snapshots', ['status' => 'no_customer']);
        $this->assertDatabaseHas('sale_loyalty_snapshots', ['status' => 'disabled']);
        $this->assertDatabaseCount('loyalty_entries', 0);
    }

    public function test_point_audit_failure_rolls_back_sale_payment_cash_sequence_and_exact_retry(): void
    {
        $this->configure();
        $this->policy();
        $order = $this->order();
        $cash = $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes());
        $settings = $this->scope(fn () => SalesSetting::firstOrFail()->getAttributes());
        $body = ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $this->cash, 'cash_revision' => $cash['revision'], 'order_revision' => $order['revision'], 'settings_revision' => $settings['revision'], 'discount_amount' => '0', 'expected_total' => '121', 'received_amount' => '121'];
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'customer.loyalty.earn') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $url = '/api/v1/orders/'.$order['id'].'/collect';
        $this->postJson($url, $body)->assertServerError();
        foreach (['sales', 'payments', 'loyalty_entries', 'sale_loyalty_snapshots'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame($cash, $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes()));
        $this->assertSame($settings, $this->scope(fn () => SalesSetting::firstOrFail()->getAttributes()));
        $fail = false;
        $this->postJson($url, $body)->assertCreated();
        $this->postJson($url, $body)->assertCreated();
        $this->assertDatabaseCount('loyalty_entries', 1);
        $this->scope(function () {
            $this->expectException(\LogicException::class);
            LoyaltyEntry::firstOrFail()->update(['points' => '999']);
        });
    }

    public function test_refund_audit_failure_rolls_back_financial_compensation_and_point_reversal(): void
    {
        $this->configure();
        $this->policy();
        $sale = $this->collect($this->order());
        $cash = $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes());
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'customer.loyalty.reverse') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'cash_session_id' => $this->cash, 'cash_revision' => $cash['revision'], 'reason' => 'Devolucion autorizada'];
        $url = '/api/v1/sales/'.$sale['id'].'/refund';
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('sale_refunds', 0);
        $this->assertDatabaseCount('loyalty_entries', 1);
        $this->assertSame($cash, $this->scope(fn () => CashSession::findOrFail($this->cash)->getAttributes()));
        $this->report()->assertOk()->assertJsonPath('balance', '8');
        $fail = false;
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, $body)->assertOk();
        $this->report()->assertOk()->assertJsonPath('balance', '0');
        $this->assertDatabaseCount('loyalty_entries', 2);
    }

    public function test_refunded_partial_sale_never_earns_after_remaining_balance_is_collected(): void
    {
        $this->configure();
        $this->policy();
        $sale = $this->collect($this->order(), [], '10');
        $payment = $this->scope(fn () => Payment::where('sale_id', $sale['id'])->firstOrFail());
        $sale = $this->postJson('/api/v1/sales/'.$sale['id'].'/refunds', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_refundable' => '10', 'cash_session_id' => $this->cash, 'cash_revision' => 2, 'reason' => 'Devolucion autorizada', 'refunds' => [['payment_id' => $payment->id, 'amount' => '1']]])->assertOk()->json('data');
        $method = $this->scope(fn () => PaymentMethod::where('code', 'cash')->firstOrFail());
        $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '111', 'cash_session_id' => $this->cash, 'cash_revision' => 3, 'payments' => [['payment_method_id' => $method->id, 'method_revision' => 1, 'amount' => '111', 'received_amount' => '111']]])->assertOk();
        $this->assertDatabaseCount('loyalty_entries', 0);
    }

    public function test_table_and_takeaway_linked_customers_use_the_same_point_ledger(): void
    {
        $this->configure();
        $this->policy();
        foreach (['dine_in', 'takeaway'] as $channel) {
            $order = $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'channel' => $channel, 'currency' => 'COP', 'customer_id' => $this->customer, 'customer_revision' => 1, 'items' => [['product_id' => $this->product, 'product_revision' => 1, 'expected_unit_price' => '121', 'quantity' => 1]]])->assertCreated()->json('data');
            $sale = $this->collect($order);
            $this->putJson('/api/v1/orders/'.$order['id'].'/customer', ['idempotency_key' => (string) Str::uuid(), 'revision' => $order['revision'] + 1, 'customer_id' => null, 'customer_name' => 'Otro', 'reference' => null, 'reason' => 'Cambio posterior'])->assertConflict();
            $this->assertDatabaseHas('sale_loyalty_snapshots', ['sale_id' => $sale['id'], 'customer_id' => $this->customer, 'potential_points' => '8']);
        }
        $this->report()->assertOk()->assertJsonPath('balance', '16')->assertJsonCount(2, 'data');
    }

    public function test_configuring_redemption_never_automatically_spends_points_or_discounts_a_sale(): void
    {
        $this->configure();
        $this->policy(['redemption_enabled' => true, 'redemption_points' => '50', 'redemption_amount' => '500']);
        $sale = $this->collect($this->order());
        $this->assertSame('121.0000', $sale['total']);
        $this->assertSame('0.0000', $sale['discount_amount']);
        $this->report()->assertOk()->assertJsonPath('balance', '8')->assertJsonCount(1, 'data')->assertJsonPath('data.0.kind', 'earn');
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('cash_sessions', ['id' => $this->cash, 'expected_amount' => '1121.0000']);
    }

    public function test_customer_points_are_scoped_by_permissions_tenant_and_authorized_branch(): void
    {
        $other = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'loyalty-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($other);
        $this->report()->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->report()->assertNotFound();
        $this->owner->all_branches = true;
        $role = $this->scope(fn () => Role::create(['name' => 'Sin fidelizacion', 'is_owner' => false]));
        $role->permissions()->attach(Permission::where('key', 'customers.view')->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->report()->assertForbidden();
    }
}
