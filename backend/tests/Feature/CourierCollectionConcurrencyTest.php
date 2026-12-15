<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Category;
use App\Models\CourierCollection;
use App\Models\CourierSettlement;
use App\Models\OrderDelivery;
use App\Models\Product;
use App\Models\Role;
use App\Models\SaleRefund;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class CourierCollectionConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_delivery_deadline_competing_revisions_accept_only_one_update(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Plazos SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Operador', 'email' => 'deadline-sql@example.test', 'password' => 'SeguraNexora123']);
        $branch = app(TenantContext::class)->run($actor->tenant_id, fn () => Branch::firstOrFail()->id);
        $job = ['operation' => 'delivery.deadline', 'actor_id' => $actor->id, 'resource_id' => $branch, 'data' => ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'revision' => 0, 'minutes' => 20, 'reason' => 'Plazo concurrente']];
        $other = $job;
        $other['data']['idempotency_key'] = (string) Str::uuid();
        $other['data']['minutes'] = 40;
        $accepted = array_column($this->race([$job, $other]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseHas('delivery_policies', ['branch_id' => $branch, 'deadline_revision' => 1, 'is_enabled' => false]);
    }

    public function test_parallel_collection_and_remittance_do_not_duplicate_sales_payments_or_cash(): void
    {
        $this->settlementRace(false);
    }

    public function test_restricted_collection_settlement_concurrency_keeps_existing_payment_once(): void
    {
        $this->settlementRace(true);
    }

    private function settlementRace(bool $restricted): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Cobro reparto SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Operador', 'email' => 'collection-sql@example.test', 'password' => 'SeguraNexora123']);
        [$branch, $product, $courier] = app(TenantContext::class)->run($actor->tenant_id, function () {
            $category = Category::create(['name' => 'Carta', 'color' => '#7255db']);
            $product = Product::create(['name' => 'Pizza', 'sku' => 'COURIER-SQL', 'category_id' => $category->id, 'sale_price' => '100.01', 'is_active' => true, 'is_available' => true]);

            return [Branch::firstOrFail()->id, $product->id, User::factory()->create(['role_id' => Role::where('name', 'Repartidor')->firstOrFail()->id, 'all_branches' => true])->id];
        });
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        $key = fn () => ['idempotency_key' => (string) Str::uuid()];
        $this->putJson('/api/v1/sales/settings', ['revision' => 1, 'confirmed' => true, 'tax_mode' => 'none', 'tax_name' => 'Sin impuesto', 'tax_rate' => '0'])->assertOk();
        $order = $this->postJson('/api/v1/orders', [...$key(), 'branch_id' => $branch, 'channel' => 'delivery', 'currency' => 'COP', 'delivery' => ['recipient_name' => 'Ana', 'phone' => '3001234567', 'address' => 'Calle de prueba 123'], 'items' => [['product_id' => $product, 'product_revision' => 1, 'quantity' => 1, 'expected_unit_price' => '100.01']]])->assertCreated()->json('data');
        foreach (['preparing', 'ready'] as $i => $status) {
            $this->postJson('/api/v1/orders/'.$order['id'].'/status', [...$key(), 'revision' => $i + 1, 'status' => $status])->assertOk();
        }
        $delivery = app(TenantContext::class)->run($actor->tenant_id, fn () => OrderDelivery::firstOrFail());
        $this->postJson('/api/v1/deliveries/'.$delivery->id.'/status', [...$key(), 'revision' => 1, 'status' => 'assigned', 'courier_id' => $courier])->assertOk();
        $this->postJson('/api/v1/deliveries/'.$delivery->id.'/status', [...$key(), 'revision' => 2, 'status' => 'out_for_delivery'])->assertOk();
        $job = ['operation' => 'courier.collect', 'actor_id' => $actor->id, 'resource_id' => $delivery->id, 'data' => [...$key(), 'delivery_revision' => 3, 'order_revision' => 3, 'settings_revision' => 2, 'expected_total' => '100.01', 'received_amount' => '110', 'confirmed_received' => true, 'reason' => 'Cobro recibido en reparto']];
        $this->assertSame([true, true], array_column($this->race([$job, $job]), 'accepted'));
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('cash_movements', 0);
        $collection = app(TenantContext::class)->run($actor->tenant_id, fn () => CourierCollection::firstOrFail());
        $register = $this->getJson('/api/v1/cash/registers')->assertOk()->json('data.0.id');
        $opening = [...$key(), 'opening_amount' => '1000', 'currency' => 'COP'];
        if ($restricted) {
            $opening += ['completion_custody_id' => $collection->id, 'completion_custody_kind' => 'courier_settle', 'completion_custody_revision' => 1, 'completion_expected_pending' => '100.01', 'completion_mode' => 'courier_settle', 'completion_reason' => 'Recibir rendicion previa', 'completion_confirmed' => true];
        }
        $cash = $this->postJson('/api/v1/cash/registers/'.$register.'/open', $opening)->assertCreated()->json('data');
        $job = ['operation' => 'courier.settle', 'actor_id' => $actor->id, 'resource_id' => $collection->id, 'data' => [...$key(), 'collection_revision' => 1, 'expected_pending' => '100.01', 'amount' => '60', 'cash_session_id' => $cash['id'], 'cash_revision' => 1, 'confirmed_handover' => true, 'reason' => 'Ingreso físico a caja']];
        $other = $job;
        $other['data']['idempotency_key'] = (string) Str::uuid();
        $accepted = array_column($this->race([$job, $other]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('courier_settlements', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('cash_sessions', ['id' => $cash['id'], 'expected_amount' => '1060.0000']);
        $refund = ['operation' => 'courier.refund', 'actor_id' => $actor->id, 'resource_id' => $collection->id, 'data' => [...$key(), 'sale_revision' => 2, 'expected_refundable' => '100.01', 'collection_revision' => 2, 'expected_pending' => '40.01', 'confirmed_handover' => true, 'reason' => 'Devolucion desde custodia concurrente', 'refunds' => [['payment_id' => $collection->payment_id, 'amount' => '30']]]];
        $settle = ['operation' => 'courier.settle', 'actor_id' => $actor->id, 'resource_id' => $collection->id, 'data' => [...$key(), 'collection_revision' => 2, 'expected_pending' => '40.01', 'amount' => '30', 'cash_session_id' => $cash['id'], 'cash_revision' => 2, 'confirmed_handover' => true, 'reason' => 'Rendicion concurrente']];
        $accepted = array_column($this->race([$refund, $settle]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertSame('10.0100', app(TenantContext::class)->run($actor->tenant_id, fn () => CourierCollection::firstOrFail()->pending()));
        $this->assertSame(2, CourierSettlement::withoutGlobalScopes()->count() + SaleRefund::withoutGlobalScopes()->count());
    }
}
