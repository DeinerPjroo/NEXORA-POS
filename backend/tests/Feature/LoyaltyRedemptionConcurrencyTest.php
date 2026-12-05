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

class LoyaltyRedemptionConcurrencyTest extends SqlConcurrencyTestCase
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

    private function work(string $email = 'redemption-race@example.test', bool $open = true): array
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
        app(TenantContext::class)->run($work['owner']->tenant_id, fn () => LoyaltyPolicy::create(['branch_id' => $work['branch'], 'actor_id' => $work['owner']->id, 'revision' => 1, 'schema_version' => 2, 'is_enabled' => true, 'step_amount' => '30', 'points_per_step' => 2, 'basis' => 'product_net_ex_tax', 'rounding' => 'floor_steps', 'redemption_enabled' => true, 'redemption_points' => '2', 'redemption_amount' => '10', 'redemption_mode' => 'fixed_discount', 'currency' => 'COP', 'timezone' => 'America/Bogota', 'effective_at' => now()->subMinute(), 'created_at' => now()->subMinutes(2), 'reason' => 'Fixture aislado', ...$extra]));
    }

    private function nextOrder(array $work, ?int $product = null, string $price = '100.01'): array
    {
        return $this->postJson('/api/v1/orders', [...$this->key(), 'branch_id' => $work['branch'], 'channel' => 'delivery', 'currency' => 'COP', 'delivery' => ['customer_id' => $work['customer'], 'customer_revision' => 1, 'recipient_name' => 'Laura', 'phone' => '3001234567', 'address' => 'Calle 10 numero 20'], 'items' => [['product_id' => $product ?? $work['product'], 'product_revision' => 1, 'expected_unit_price' => $price, 'quantity' => 1]]])->assertCreated()->json('data');
    }

    private function redeemData(array $work, array $extra = []): array
    {
        return [...$this->collect($work), 'cash_revision' => 2, 'expected_total' => '70.01', 'received_amount' => '70.01', 'loyalty_points' => '6', 'loyalty_policy_revision' => 1, 'expected_loyalty_balance' => '6', ...$extra];
    }

    public function test_concurrent_exact_redemption_and_refund_retries_preserve_one_effect_each(): void
    {
        $work = $this->work();
        $this->activeRule($work);
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->collect($work))->assertCreated();
        $order = $this->nextOrder($work);
        $job = $this->job($work, 'sale.collect', $order['id'], $this->redeemData($work));
        $r = $this->race([$job, $job]);
        $this->assertSame([true, true], array_column($r, 'accepted'));
        $this->assertSame($r[0]['id'], $r[1]['id']);
        $this->assertDatabaseCount('sales', 2);
        $this->assertDatabaseCount('payments', 2);
        $this->assertSame(1, DB::table('loyalty_entries')->where('kind', 'redeem')->count());
        $sale = DB::table('sales')->where('id', $r[0]['id'])->first();
        $payment = DB::table('payments')->where('sale_id', $sale->id)->first();
        $refund = $this->job($work, 'sale.refunds', $sale->id, [...$this->key(), 'sale_revision' => $sale->revision, 'expected_refundable' => '70.01', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 3, 'reason' => 'Devolver cobro completo', 'refunds' => [['payment_id' => $payment->id, 'amount' => '70.01']]]);
        $this->assertSame([true, true], array_column($this->race([$refund, $refund]), 'accepted'));
        $this->assertSame(1, DB::table('loyalty_entries')->where('kind', 'redeem_return')->count());
        $this->getJson('/api/v1/customers/'.$work['customer'].'/loyalty')->assertOk()->assertJsonPath('balance', '6');
        $this->assertDatabaseHas('cash_sessions', ['id' => $work['session']['id'], 'expected_amount' => '200.0100']);
    }

    public function test_two_cashiers_in_different_registers_cannot_spend_the_same_balance(): void
    {
        $work = $this->work();
        $this->activeRule($work);
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->collect($work))->assertCreated();
        $register = $this->postJson('/api/v1/cash/registers', [...$this->key(), 'branch_id' => $work['branch'], 'name' => 'Segunda', 'code' => 'SECOND'])->assertCreated()->json('data.id');
        $session = $this->postJson('/api/v1/cash/registers/'.$register.'/open', [...$this->key(), 'opening_amount' => '100', 'currency' => 'COP'])->assertCreated()->json('data.id');
        $a = $this->nextOrder($work);
        $b = $this->nextOrder($work);
        $jobs = [$this->job($work, 'sale.collect', $a['id'], $this->redeemData($work)), $this->job($work, 'sale.collect', $b['id'], $this->redeemData($work, ['cash_session_id' => $session, 'cash_revision' => 1]))];
        $accepted = array_column($this->race($jobs), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('sales', 2);
        $this->assertDatabaseCount('payments', 2);
        $this->assertSame(1, DB::table('loyalty_entries')->where('kind', 'redeem')->count());
        $this->getJson('/api/v1/customers/'.$work['customer'].'/loyalty')->assertOk()->assertJsonPath('balance', '4');
    }

    public function test_redemption_keeps_integer_precision_beyond_javascript_safe_integer(): void
    {
        $work = $this->work();
        $this->activeRule($work, ['step_amount' => '0.01', 'points_per_step' => 1000000, 'redemption_points' => '9007199254740993', 'redemption_amount' => '1']);
        $category = app(TenantContext::class)->run($work['owner']->tenant_id, fn () => Category::firstOrFail()->id);
        $product = $this->postJson('/api/v1/products', ['name' => 'Producto preciso', 'sku' => 'PRECISE', 'category_id' => $category, 'sale_price' => '100000000000.01', 'currency' => 'COP', 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $seed = $this->nextOrder($work, $product, '100000000000.01');
        $this->postJson('/api/v1/orders/'.$seed['id'].'/collect', [...$this->collect($work), 'expected_total' => '100000000000.01', 'received_amount' => '100000000000.01'])->assertCreated();
        $this->activeRule($work, ['revision' => 2, 'is_enabled' => false, 'redemption_points' => '9007199254740993', 'redemption_amount' => '1']);
        $order = $this->nextOrder($work);
        $this->postJson('/api/v1/orders/'.$order['id'].'/collect', $this->redeemData($work, ['loyalty_points' => '9007199254740993', 'loyalty_policy_revision' => 2, 'expected_loyalty_balance' => '10000000000001000000', 'expected_total' => '99.01', 'received_amount' => '99.01']))->assertCreated()->assertJsonPath('data.loyalty_redemption.points', '9007199254740993');
        $this->getJson('/api/v1/customers/'.$work['customer'].'/loyalty')->assertOk()->assertJsonPath('balance', '9990992800746259007');
    }
}
