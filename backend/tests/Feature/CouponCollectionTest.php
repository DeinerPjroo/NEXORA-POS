<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\SalesSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class CouponCollectionTest extends TestCase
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

    private function coupon(): void
    {
        $this->postJson('/api/v1/coupons', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'code' => 'C10', 'name' => 'Cupon de prueba', 'is_active' => true, 'reason' => 'Prueba autorizada', 'expected_currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'discount_amount' => '10.00', 'minimum_subtotal' => '100.00', 'maximum_uses' => 1, 'starts_on' => now('America/Bogota')->toDateString(), 'ends_on' => now('America/Bogota')->addDay()->toDateString(), 'channels' => ['delivery']])->assertCreated();
    }

    public function test_coupon_is_discounted_once_and_limit_survives_refund(): void
    {
        $this->configure();
        $this->coupon();
        $order = $this->order();
        $quote = $this->getJson('/api/v1/orders/'.$order['id'].'/quote?discount_amount=0&coupon_code=C10')->assertOk()->json('data');
        $this->assertSame('111.0000', $quote['total']);
        $sale = $this->collect($order, ['coupon_code' => 'C10', 'coupon_revision' => 1, 'expected_coupon_uses' => 0]);
        $this->assertSame('111.0000', $sale['total']);
        $this->assertDatabaseCount('coupon_uses', 1);
        $this->refund($sale, '111');
        $this->assertDatabaseCount('coupon_uses', 1);
        $next = $this->order();
        $this->getJson('/api/v1/orders/'.$next['id'].'/quote?discount_amount=0&coupon_code=C10')->assertConflict();
    }

    public function test_stale_revision_or_missing_confirmation_never_creates_sale(): void
    {
        $this->configure();
        $this->coupon();
        $order = $this->order();
        $cash = $this->scope(fn () => CashSession::findOrFail($this->cash)->revision);
        $settings = $this->scope(fn () => SalesSetting::firstOrFail()->revision);
        $body = ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $this->cash, 'cash_revision' => $cash, 'order_revision' => $order['revision'], 'settings_revision' => $settings, 'discount_amount' => '0', 'coupon_code' => 'C10', 'coupon_revision' => 2, 'expected_coupon_uses' => 0, 'expected_total' => '111', 'received_amount' => '111'];
        $this->postJson('/api/v1/orders/'.$order['id'].'/collect', $body)->assertConflict();
        unset($body['coupon_revision']);
        $this->postJson('/api/v1/orders/'.$order['id'].'/collect', $body)->assertConflict();
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('coupon_uses', 0);
    }

    private function refund(array $sale, string $amount): array
    {
        $payment = $this->scope(fn () => Payment::where('sale_id', $sale['id'])->firstOrFail());

        return $this->postJson('/api/v1/sales/'.$sale['id'].'/refunds', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_refundable' => bcadd($sale['total'], '0', 2), 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'reason' => 'Devolucion autorizada', 'refunds' => [['payment_id' => $payment->id, 'amount' => $amount]]])->assertOk()->json('data');
    }

    private function confirmedBody(array $order): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $this->cash, 'cash_revision' => $this->scope(fn () => CashSession::findOrFail($this->cash)->revision), 'order_revision' => $order['revision'], 'settings_revision' => $this->scope(fn () => SalesSetting::firstOrFail()->revision), 'discount_amount' => '0', 'coupon_code' => 'C10', 'coupon_revision' => 1, 'expected_coupon_uses' => 0, 'expected_total' => '111', 'received_amount' => '111'];
    }

    public function test_retries_require_permission_and_branch_access_and_do_not_duplicate_usage(): void
    {
        $this->configure();
        $this->coupon();
        $order = $this->order();
        $body = $this->confirmedBody($order);
        $url = '/api/v1/orders/'.$order['id'].'/collect';
        $id = $this->postJson($url, $body)->assertCreated()->json('data.id');
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('coupon_uses', 1);
        $this->assertDatabaseCount('payments', 1);
        $permission = Permission::where('key', 'coupons.redeem')->firstOrFail();
        $this->scope(fn () => $this->owner->role->permissions()->detach($permission->id));
        $this->actingAs($this->owner->fresh());
        $this->postJson($url, $body)->assertForbidden();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->postJson($url, $body)->assertNotFound();
    }

    public function test_audit_failure_rolls_back_usage_sale_and_payment_then_exact_retry_succeeds(): void
    {
        $this->configure();
        $this->coupon();
        $order = $this->order();
        $body = $this->confirmedBody($order);
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'customer.coupon.redeemed') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $url = '/api/v1/orders/'.$order['id'].'/collect';
        $this->postJson($url, $body)->assertServerError();
        foreach (['sales', 'payments', 'coupon_uses'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $fail = false;
        $this->postJson($url, $body)->assertCreated();
        $this->postJson($url, $body)->assertCreated();
        foreach (['sales', 'payments', 'coupon_uses'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
    }

    public function test_ineligible_dates_channel_currency_minimum_and_manual_discount_are_rejected(): void
    {
        $this->configure();
        $this->coupon();
        $order = $this->order();
        $url = '/api/v1/orders/'.$order['id'].'/quote?discount_amount=0&coupon_code=C10';
        $this->getJson($url.'&discount_type=percentage&discount_value=10')->assertUnprocessable();
        $this->getJson('/api/v1/orders/'.$order['id'].'/quote?discount_amount=1&coupon_code=C10')->assertUnprocessable();
        foreach ([['channels' => ['takeaway']], ['currency' => 'USD'], ['is_active' => false], ['starts_on' => now('America/Bogota')->addDay()->toDateString()], ['ends_on' => now('America/Bogota')->subDay()->toDateString()]] as $change) {
            $before = $this->scope(fn () => Coupon::firstOrFail()->only(array_keys($change)));
            $this->scope(fn () => Coupon::firstOrFail()->update($change));
            $this->getJson($url)->assertConflict();
            $this->scope(fn () => Coupon::firstOrFail()->update($before));
        }
        $this->scope(fn () => Coupon::firstOrFail()->update(['minimum_subtotal' => '200']));
        $this->getJson($url)->assertUnprocessable();
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('coupon_uses', 0);
    }
}
