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
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class OrderCustomerIdentityConcurrencyTest extends SqlConcurrencyTestCase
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

    private function work(string $email = 'identity-race@example.test', bool $open = true): array
    {
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Concurrencia', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Ana', 'email' => $email, 'password' => 'SeguraNexora123']);
        Auth::guard('sanctum')->forgetUser();
        $this->actingAs($owner);
        [$branch, $product] = app(TenantContext::class)->run($owner->tenant_id, function () {
            $category = Category::create(['name' => 'Carta', 'color' => '#8271FF']);
            $product = Product::create(['name' => 'Menú', 'sku' => 'RACE', 'category_id' => $category->id, 'sale_price' => '100.01', 'is_active' => true, 'is_available' => true]);

            return [Branch::firstOrFail()->id, $product->id];
        });
        $order = $this->postJson('/api/v1/orders', [...$this->key(), 'branch_id' => $branch, 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $product, 'quantity' => 1, 'product_revision' => 1, 'expected_unit_price' => '100.01']]])->assertCreated()->json('data');
        $this->putJson('/api/v1/sales/settings', ['revision' => 1, 'confirmed' => true, 'tax_mode' => 'none', 'tax_name' => 'Prueba', 'tax_rate' => '0'])->assertOk();
        $register = $this->getJson('/api/v1/cash/registers')->assertOk()->json('data.0.id');
        $session = $open ? $this->postJson('/api/v1/cash/registers/'.$register.'/open', [...$this->key(), 'opening_amount' => '100', 'currency' => 'COP'])->assertCreated()->json('data') : null;

        return compact('owner', 'branch', 'product', 'order', 'register', 'session');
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

    private function customer(array $work, string $name): int
    {
        return $this->postJson('/api/v1/customers', [...$this->key(), 'branch_id' => $work['branch'], 'name' => $name, 'phone' => '3001234567'])->assertCreated()->json('data.id');
    }

    public function test_concurrent_customer_changes_and_replays_preserve_one_explicit_identity(): void
    {
        $work = $this->work();
        $first = $this->customer($work, 'Laura');
        $second = $this->customer($work, 'Carlos');
        $data = [...$this->key(), 'revision' => 1, 'customer_id' => $first, 'customer_revision' => 1, 'customer_name' => null, 'reference' => null, 'reason' => 'Vinculo autorizado'];
        $jobs = [$this->job($work, 'order.customer', $work['order']['id'], $data), $this->job($work, 'order.customer', $work['order']['id'], [...$data, ...$this->key(), 'customer_id' => $second])];
        $r = $this->race($jobs);
        $accepted = array_column($r, 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = $jobs[array_search(true, $accepted, true)];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseHas('orders', ['id' => $work['order']['id'], 'revision' => 2, 'customer_id' => $winner['data']['customer_id'], 'subtotal' => '100.0100']);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_customer_link_cannot_race_collection_into_reassigned_sale_points(): void
    {
        $work = $this->work();
        $customer = $this->customer($work, 'Laura');
        app(TenantContext::class)->run($work['owner']->tenant_id, fn () => LoyaltyPolicy::create(['branch_id' => $work['branch'], 'actor_id' => $work['owner']->id, 'revision' => 1, 'schema_version' => 1, 'is_enabled' => true, 'step_amount' => '30', 'points_per_step' => 2, 'basis' => 'product_net_ex_tax', 'rounding' => 'floor_steps', 'currency' => 'COP', 'timezone' => 'America/Bogota', 'effective_at' => now()->subMinute(), 'created_at' => now()->subMinutes(2), 'reason' => 'Fixture aislado']));
        $link = $this->job($work, 'order.customer', $work['order']['id'], [...$this->key(), 'revision' => 1, 'customer_id' => $customer, 'customer_revision' => 1, 'customer_name' => null, 'reference' => null, 'reason' => 'Vinculo autorizado']);
        $collect = $this->job($work, 'sale.collect', $work['order']['id'], $this->collect($work));
        $r = $this->race([$link, $collect]);
        $accepted = array_column($r, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        if ($r[1]['accepted']) {
            $this->assertDatabaseHas('sale_loyalty_snapshots', ['status' => 'no_customer', 'customer_id' => null]);
            $this->assertDatabaseHas('orders', ['id' => $work['order']['id'], 'customer_id' => null]);
        } else {
            $this->assertDatabaseCount('sales', 0);
            $this->assertDatabaseHas('orders', ['id' => $work['order']['id'], 'customer_id' => $customer]);
        }
        $this->assertDatabaseCount('loyalty_entries', 0);
    }
}
