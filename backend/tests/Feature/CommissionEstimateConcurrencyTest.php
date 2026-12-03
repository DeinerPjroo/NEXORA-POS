<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Category;
use App\Models\CommissionPolicy;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class CommissionEstimateConcurrencyTest extends SqlConcurrencyTestCase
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

    private function work(string $email = 'commission-race@example.test', bool $open = true): array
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

    private function activeRule(array $work): void
    {
        app(TenantContext::class)->run($work['owner']->tenant_id, function () use ($work) {
            CommissionPolicy::create(['branch_id' => $work['branch'], 'actor_id' => $work['owner']->id, 'revision' => 1, 'schema_version' => 1, 'is_enabled' => true, 'percentage' => '5', 'basis' => 'product_net_ex_tax', 'attribution' => 'order_creator', 'currency' => 'COP', 'timezone' => 'America/Bogota', 'effective_at' => now()->subMinute(), 'created_at' => now()->subMinutes(2), 'reason' => 'Fixture aislado de regla vigente']);
        });
    }

    public function test_concurrent_collect_retries_keep_one_snapshot_and_one_financial_effect(): void
    {
        $work = $this->work();
        $this->activeRule($work);
        $job = $this->job($work, 'sale.collect', $work['order']['id'], $this->collect($work));
        $results = $this->race([$job, $job]);
        $this->assertSame([true, true], array_column($results, 'accepted'));
        $this->assertSame($results[0]['id'], $results[1]['id']);
        foreach (['sales', 'payments', 'cash_movements', 'sale_commission_snapshots'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        $this->assertDatabaseHas('sale_commission_snapshots', ['sale_id' => $results[0]['id'], 'policy_revision' => 1, 'employee_id' => $work['owner']->id, 'status' => 'ready', 'base_amount' => '100.0100', 'commission_amount' => '5.0000']);
        $this->assertDatabaseHas('cash_sessions', ['id' => $work['session']['id'], 'expected_amount' => '200.0100', 'revision' => 2]);
    }

    public function test_future_rule_and_sale_race_preserve_active_rule_and_snapshot_history(): void
    {
        $work = $this->work();
        $this->activeRule($work);
        $collect = $this->job($work, 'sale.collect', $work['order']['id'], $this->collect($work));
        $rule = $this->job($work, 'commission.policy', 0, [...$this->key(), 'branch_id' => $work['branch'], 'revision' => 1, 'currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'is_enabled' => true, 'percentage' => '20', 'basis' => 'product_net_ex_tax', 'attribution' => 'initial_waiter', 'reason' => 'Regla prospectiva autorizada']);
        $this->assertSame([true, true], array_column($this->race([$collect, $rule]), 'accepted'));
        $this->assertDatabaseCount('commission_policies', 2);
        $this->assertDatabaseHas('sale_commission_snapshots', ['policy_revision' => 1, 'percentage' => '5.0000', 'attribution' => 'order_creator', 'commission_amount' => '5.0000']);
        $this->assertSame([true, true], array_column($this->race([$collect, $collect]), 'accepted'));
        $this->assertDatabaseCount('sale_commission_snapshots', 1);
        $this->assertDatabaseCount('payments', 1);
    }
}
