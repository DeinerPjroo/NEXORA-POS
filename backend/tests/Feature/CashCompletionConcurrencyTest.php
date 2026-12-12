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

class CashCompletionConcurrencyTest extends SqlConcurrencyTestCase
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

    private function work(string $email = 'race@example.test', bool $open = true): array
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

    private function oneAccepted(array $results): void
    {
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame([200, 409], $statuses);
    }

    public function test_restricted_cash_open_and_collection_races_preserve_one_session_and_payment(): void
    {
        $work = $this->work('completion-race@example.test', false);
        $opening = [...$this->key(), 'opening_amount' => '0', 'currency' => 'COP', 'completion_order_id' => $work['order']['id'], 'completion_order_revision' => 1, 'completion_mode' => 'settle', 'completion_reason' => 'Cuenta previa autorizada', 'completion_confirmed' => true];
        $first = $this->job($work, 'cash.open', $work['register'], $opening);
        $second = [...$first, 'data' => [...$opening, ...$this->key()]];
        $results = $this->race([$first, $second]);
        $this->oneAccepted($results);
        $winner = $results[0]['accepted'] ? $first : $second;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $work['session'] = ['id' => $results[$results[0]['accepted'] ? 0 : 1]['id']];
        $collect = $this->job($work, 'sale.collect', $work['order']['id'], $this->collect($work));
        $results = $this->race([$collect, [...$collect, 'data' => [...$collect['data'], ...$this->key()]]]);
        $this->oneAccepted($results);
        $this->assertDatabaseCount('cash_sessions', 1);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('cash_sessions', ['id' => $work['session']['id'], 'completion_order_id' => $work['order']['id'], 'revision' => 2, 'expected_amount' => '100.0100']);
    }
}
