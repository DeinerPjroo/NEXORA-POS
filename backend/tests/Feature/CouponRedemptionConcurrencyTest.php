<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class CouponRedemptionConcurrencyTest extends SqlConcurrencyTestCase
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

    private function nextOrder(array $work, ?int $product = null, string $price = '100.01'): array
    {
        return $this->postJson('/api/v1/orders', [...$this->key(), 'branch_id' => $work['branch'], 'channel' => 'delivery', 'currency' => 'COP', 'delivery' => ['customer_id' => $work['customer'], 'customer_revision' => 1, 'recipient_name' => 'Laura', 'phone' => '3001234567', 'address' => 'Calle 10 numero 20'], 'items' => [['product_id' => $product ?? $work['product'], 'product_revision' => 1, 'expected_unit_price' => $price, 'quantity' => 1]]])->assertCreated()->json('data');
    }

    public function test_two_registers_cannot_redeem_the_last_use_twice_and_replays_remain_exact(): void
    {
        $w = $this->work();
        $this->postJson('/api/v1/coupons', [...$this->key(), 'branch_id' => $w['branch'], 'code' => 'LAST', 'name' => 'Last use', 'is_active' => true, 'reason' => 'Authorized coupon', 'expected_currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'discount_amount' => '10.00', 'minimum_subtotal' => '100.00', 'maximum_uses' => 1, 'starts_on' => now('America/Bogota')->toDateString(), 'ends_on' => now('America/Bogota')->addDay()->toDateString(), 'channels' => ['delivery']])->assertCreated();
        $second = $this->postJson('/api/v1/cash/registers', [...$this->key(), 'branch_id' => $w['branch'], 'code' => 'SECOND', 'name' => 'Second register'])->assertCreated()->json('data.id');
        $session = $this->postJson('/api/v1/cash/registers/'.$second.'/open', [...$this->key(), 'opening_amount' => '100', 'currency' => 'COP'])->assertCreated()->json('data.id');
        $a = $w['order'];
        $b = $this->nextOrder($w);
        $data = [...$this->collect($w), 'coupon_code' => 'LAST', 'coupon_revision' => 1, 'expected_coupon_uses' => 0, 'expected_total' => '90.01', 'received_amount' => '90.01'];
        $jobs = [$this->job($w, 'sale.collect', $a['id'], $data), $this->job($w, 'sale.collect', $b['id'], [...$data, ...$this->key(), 'cash_session_id' => $session])];
        $r = $this->race($jobs);
        $accepted = array_column($r, 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = $jobs[array_search(true, $accepted, true)];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        foreach (['sales', 'payments', 'coupon_uses'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
    }
}
