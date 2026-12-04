<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Category;
use App\Models\LoyaltyPolicy;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class LoyaltyEarningConcurrencyTest extends SqlConcurrencyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireSql();
        PermissionCatalog::seed();
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
    }

    private function key(): array
    {
        return ['idempotency_key' => (string) Str::uuid()];
    }

    private function work(string $email = 'loyalty-earning-race@example.test', bool $open = true): array
    {
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Concurrencia', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Ana', 'email' => $email, 'password' => 'SeguraNexora123']);
        Auth::guard('sanctum')->forgetUser();
        $this->actingAs($owner);
        [$branch, $product] = app(TenantContext::class)->run($owner->tenant_id, function () {
            $category = Category::create(['name' => 'Carta', 'color' => '#8271FF']);
            $product = Product::create(['name' => 'Menú', 'sku' => 'RACE', 'category_id' => $category->id, 'sale_price' => '100.01', 'is_active' => true, 'is_available' => true]);

            return [Branch::firstOrFail()->id, $product->id];
        });
        $customer = $this->postJson('/api/v1/customers', [...$this->key(), 'branch_id' => $branch, 'name' => 'Laura', 'phone' => '3001234567'])->assertCreated()->json('data.id');
        $order = $this->postJson('/api/v1/orders', [...$this->key(), 'branch_id' => $branch, 'channel' => 'delivery', 'delivery' => ['customer_id' => $customer, 'customer_revision' => 1, 'recipient_name' => 'Laura', 'phone' => '3001234567', 'address' => 'Calle 10 numero 20'], 'currency' => 'COP', 'items' => [['product_id' => $product, 'quantity' => 1, 'product_revision' => 1, 'expected_unit_price' => '100.01']]])->assertCreated()->json('data');
        $this->putJson('/api/v1/sales/settings', ['revision' => 1, 'confirmed' => true, 'tax_mode' => 'none', 'tax_name' => 'Prueba', 'tax_rate' => '0'])->assertOk();
        $register = $this->getJson('/api/v1/cash/registers')->assertOk()->json('data.0.id');
        $session = $open ? $this->postJson('/api/v1/cash/registers/'.$register.'/open', [...$this->key(), 'opening_amount' => '100', 'currency' => 'COP'])->assertCreated()->json('data') : null;

        return compact('owner', 'branch', 'product', 'order', 'register', 'session', 'customer');
    }

    private function collect(array $work, ?string $amount = null): array
    {
        return [...$this->key(), 'cash_session_id' => $work['session']['id'], 'cash_revision' => 1, 'order_revision' => 1,
            'settings_revision' => 2, 'discount_amount' => '0', 'expected_total' => '100.01', 'received_amount' => $amount ?? '100.01',
            ...($amount ? ['payment_amount' => $amount] : [])];
    }

    private function job(array $work, string $operation, int $resource, array $data): array
    {
        return ['operation' => $operation, 'actor_id' => $work['owner']->id, 'resource_id' => $resource, 'data' => $data];
    }

    private function activeRule(array $work, array $extra = []): void
    {
        app(TenantContext::class)->run($work['owner']->tenant_id, fn () => LoyaltyPolicy::create(['branch_id' => $work['branch'], 'actor_id' => $work['owner']->id, 'revision' => 1, 'schema_version' => 1, 'is_enabled' => true, 'step_amount' => '30', 'points_per_step' => 2, 'basis' => 'product_net_ex_tax', 'rounding' => 'floor_steps', 'currency' => 'COP', 'timezone' => 'America/Bogota', 'effective_at' => now()->subMinute(), 'created_at' => now()->subMinutes(2), 'reason' => 'Fixture aislado', ...$extra]));
    }

    public function test_concurrent_collect_and_refund_retries_preserve_one_credit_and_one_reversal(): void
    {
        $work = $this->work();
        $this->activeRule($work);
        $job = $this->job($work, 'sale.collect', $work['order']['id'], $this->collect($work));
        $r = $this->race([$job, $job]);
        $this->assertSame([true, true], array_column($r, 'accepted'));
        $this->assertSame($r[0]['id'], $r[1]['id']);
        $this->assertDatabaseCount('sale_loyalty_snapshots', 1);
        $this->assertDatabaseCount('loyalty_entries', 1);
        $this->assertDatabaseHas('loyalty_entries', ['kind' => 'earn', 'points' => '6', 'customer_id' => $work['customer']]);
        $sale = DB::table('sales')->where('id', $r[0]['id'])->first();
        $payment = DB::table('payments')->where('sale_id', $sale->id)->first();
        $refund = $this->job($work, 'sale.refunds', $sale->id, [...$this->key(), 'sale_revision' => $sale->revision, 'expected_refundable' => '100.01', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'reason' => 'Devolucion autorizada', 'refunds' => [['payment_id' => $payment->id, 'amount' => '1']]]);
        $this->assertSame([true, true], array_column($this->race([$refund, $refund]), 'accepted'));
        $this->assertDatabaseCount('loyalty_entries', 2);
        $this->assertDatabaseHas('loyalty_entries', ['kind' => 'reverse', 'points' => '6', 'sale_id' => $sale->id]);
        $this->assertDatabaseCount('sale_refunds', 1);
        $this->assertDatabaseHas('cash_sessions', ['id' => $work['session']['id'], 'expected_amount' => '199.0100']);
    }

    public function test_concurrent_final_payment_retries_credit_only_once_using_original_rule(): void
    {
        $work = $this->work();
        $this->activeRule($work);
        $r = $this->race([$this->job($work, 'sale.collect', $work['order']['id'], $this->collect($work, '10'))]);
        $this->assertTrue($r[0]['accepted']);
        $this->assertDatabaseCount('loyalty_entries', 0);
        $sale = DB::table('sales')->where('id', $r[0]['id'])->first();
        $method = DB::table('payment_methods')->where('tenant_id', $work['owner']->tenant_id)->where('code', 'cash')->first();
        $job = $this->job($work, 'sale.payments', $sale->id, [...$this->key(), 'sale_revision' => $sale->revision, 'expected_balance' => '90.01', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'payments' => [['payment_method_id' => $method->id, 'method_revision' => $method->revision, 'amount' => '90.01', 'received_amount' => '90.01']]]);
        $this->assertSame([true, true], array_column($this->race([$job, $job]), 'accepted'));
        $this->assertDatabaseCount('loyalty_entries', 1);
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseHas('loyalty_entries', ['kind' => 'earn', 'points' => '6']);
    }

    public function test_large_point_amounts_retain_exact_integer_precision_in_sql(): void
    {
        $work = $this->work();
        $this->activeRule($work, ['step_amount' => '0.01', 'points_per_step' => 1000000]);
        $category = app(TenantContext::class)->run($work['owner']->tenant_id, fn () => Category::firstOrFail()->id);
        $product = $this->postJson('/api/v1/products', ['name' => 'Producto preciso', 'sku' => 'PRECISE', 'category_id' => $category, 'sale_price' => '100000000000.01', 'currency' => 'COP', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $order = $this->postJson('/api/v1/orders', [...$this->key(), 'branch_id' => $work['branch'], 'channel' => 'delivery', 'currency' => 'COP', 'delivery' => ['customer_id' => $work['customer'], 'customer_revision' => 1, 'recipient_name' => 'Laura', 'phone' => '3001234567', 'address' => 'Calle 10 numero 20'], 'items' => [['product_id' => $product, 'product_revision' => 1, 'quantity' => 1, 'expected_unit_price' => '100000000000.01']]])->assertCreated()->json('data');
        $this->postJson('/api/v1/orders/'.$order['id'].'/collect', [...$this->collect($work), 'expected_total' => '100000000000.01', 'received_amount' => '100000000000.01'])->assertCreated();
        $this->getJson('/api/v1/customers/'.$work['customer'].'/loyalty')->assertOk()->assertJsonPath('balance', '10000000000001000000')->assertJsonPath('data.0.points', '10000000000001000000');
    }
}
