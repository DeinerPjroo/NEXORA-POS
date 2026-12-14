<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Sales\PaymentMethodPolicy;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentReservationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
    }

    private function owner(string $email = 'methods@example.test'): User
    {
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Oliva', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Ana', 'email' => $email, 'password' => 'SeguraNexora123']);
        $this->actingAs($owner);

        return $owner;
    }

    private function method(array $extra = []): array
    {
        return $this->postJson('/api/v1/payment-methods', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Transferencia manual', 'code' => 'transfer', 'kind' => 'non_cash', 'is_active' => true, ...$extra])->assertCreated()->json('data');
    }

    private function work(User $owner): array
    {
        [$branch, $product] = app(TenantContext::class)->run($owner->tenant_id, function () {
            $category = Category::create(['name' => 'Menú', 'color' => '#8271FF']);
            $product = Product::create(['name' => 'Menú de prueba', 'sku' => 'MENU', 'category_id' => $category->id, 'sale_price' => '100.005', 'is_active' => true, 'is_available' => true]);

            return [Branch::firstOrFail()->id, $product->id];
        });
        $order = $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $product, 'quantity' => 1, 'product_revision' => 1, 'expected_unit_price' => '100.005']]])->assertCreated()->json('data');
        $this->putJson('/api/v1/sales/settings', ['revision' => 1, 'confirmed' => true, 'tax_mode' => 'none', 'tax_name' => 'Impuesto adicional', 'tax_rate' => '0'])->assertOk();
        $register = $this->getJson('/api/v1/cash/registers')->assertOk()->json('data.0.id');
        $session = $this->postJson('/api/v1/cash/registers/'.$register.'/open', ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '0', 'currency' => 'COP'])->assertCreated()->json('data');

        return ['order' => $order, 'session' => $session];
    }

    private function payload(array $work, array $method, array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['session']['id'], 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '0', 'expected_total' => '100.01', 'received_amount' => '100.01', 'payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'payment_reference' => 'Registro manual REF-001', ...$extra];
    }

    private function capture(array $work, array $method): array
    {
        $body = ['idempotency_key' => (string) Str::uuid(), 'order_id' => $work['order']['id'], 'order_revision' => 1, 'cash_session_id' => $work['session']['id'], 'payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'amount' => '100.01'];

        return $this->postJson('/api/v1/payment-captures', $body)->assertCreated()->json('data');
    }

    private function photo(array $capture): array
    {
        $key = (string) Str::uuid();
        $file = UploadedFile::fake()->image('recibo.jpg', 100, 120);
        $body = ['idempotency_key' => $key, 'image' => $file];
        $first = $this->post('/api/v1/payment-captures/'.$capture['id'].'/evidence', $body, ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->post('/api/v1/payment-captures/'.$capture['id'].'/evidence', $body, ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.id', $first['id']);

        return $first;
    }

    private function verificationMethod(array $extra = []): array
    {
        return $this->method(['configuration' => [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'verification_requirement' => 'required', ...$extra]]);
    }

    private function decision(array $request, string $action = 'approve'): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'revision' => $request['revision'], 'action' => $action, 'reason' => $action === 'approve' ? null : 'Confirmado por el operador'];
    }

    public function test_reservations_are_real_for_table_pickup_and_delivery_without_changing_operational_state(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $branch = $work['order']['branch_id'];
        $product = DB::table('products')->where('tenant_id', $owner->tenant_id)->value('id');
        $room = $this->postJson('/api/v1/dining-rooms', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'name' => 'Salon', 'color' => '#123456', 'is_active' => true])->assertCreated()->json('data');
        $table = $this->postJson('/api/v1/dining-rooms/'.$room['id'].'/tables', ['idempotency_key' => (string) Str::uuid(), 'room_revision' => 1, 'name' => 'Mesa 1', 'shape' => 'square', 'capacity' => 4, 'color' => '#123456', 'is_active' => true])->assertCreated()->json('data');
        $session = $this->postJson('/api/v1/dining-sessions', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'tables' => [['id' => $table['id'], 'revision' => 1]], 'guest_count' => null, 'waiter_id' => null, 'notes' => ''])->assertCreated()->json('data');
        $base = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'currency' => 'COP', 'items' => [['product_id' => $product, 'quantity' => 1, 'product_revision' => 1, 'expected_unit_price' => '100.005']]];
        $dining = $this->postJson('/api/v1/orders', [...$base, 'channel' => 'dine_in', 'dining_session_id' => $session['id'], 'dining_session_revision' => 1])->assertCreated()->json('data');
        $delivery = $this->postJson('/api/v1/orders', [...$base, 'idempotency_key' => (string) Str::uuid(), 'channel' => 'delivery', 'delivery' => ['recipient_name' => 'Cliente', 'phone' => '3001234567', 'address' => 'Calle 1 2 3']])->assertCreated()->json('data');
        foreach ([$work['order'], $dining, $delivery] as $order) {
            $local = [...$work, 'order' => $order];
            $request = $this->postJson('/api/v1/orders/'.$order['id'].'/payment-verifications', $this->payload($local, $method))->assertCreated()->json('data');
            $this->getJson('/api/v1/orders/'.$order['id'].'/payment-reservations')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson(['data' => ['pending_count' => 1, 'reserved_amount' => '100.0100', 'currency' => 'COP', 'initial_pending' => true, 'accounts' => []]]);
            $this->getJson('/api/v1/orders/'.$order['id'])->assertOk()->assertJsonPath('data.payment_indicators', ['pending_count' => 1, 'latest_request_status' => 'pending']);
            if ($order['channel'] === 'dine_in') {
                $this->getJson('/api/v1/dining-rooms/'.$room['id'].'/occupancy')->assertOk()->assertJsonPath('data.0.state', 'occupied')->assertJsonPath('data.0.session.payment_checks.0.pending_count', 1);
            }
            if ($order['channel'] === 'delivery') {
                $this->getJson('/api/v1/deliveries?branch_id='.$branch)->assertOk()->assertJsonPath('data.0.status', 'pending')->assertJsonPath('data.0.payment_indicators', ['pending_count' => 1, 'latest_request_status' => 'pending']);
            }
            $this->assertDatabaseHas('orders', ['id' => $order['id'], 'status' => $order['status'], 'revision' => $order['revision']]);
            $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request, 'cancel'))->assertOk();
            $this->getJson('/api/v1/orders/'.$order['id'].'/payment-reservations')->assertOk()->assertJsonPath('data.pending_count', 0)->assertJsonPath('data.reserved_amount', '0.0000');
            $this->getJson('/api/v1/orders?branch_id='.$branch)->assertOk()->assertJsonFragment(['payment_indicators' => ['pending_count' => 0, 'latest_request_status' => 'cancelled']]);
        }
        $this->assertDatabaseHas('dining_sessions', ['id' => $session['id'], 'status' => 'open']);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('kitchen_tickets', 0);
    }

    public function test_account_reservations_share_the_enforced_limits_and_rejection_releases_them(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $cash = collect($this->getJson('/api/v1/payment-methods')->assertOk()->json('data'))->firstWhere('code', 'cash');
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $cash, ['split_count' => 2, 'account_number' => 1, 'payment_amount' => '10.01', 'received_amount' => '10.01']))->assertCreated()->json('data');
        $a = $sale['accounts'][0]['id'];
        $b = $sale['accounts'][1]['id'];
        $body = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '90', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'payments' => [['payment_method_id' => $method['id'], 'method_revision' => 1, 'amount' => '25', 'received_amount' => '25', 'reference' => 'PRIVATE-REF', 'account_id' => $b], ['payment_method_id' => $cash['id'], 'method_revision' => 1, 'amount' => '10', 'received_amount' => '10', 'account_id' => $a]]];
        $request = $this->postJson('/api/v1/sales/'.$sale['id'].'/payment-verifications', $body)->assertCreated()->json('data');
        $this->getJson('/api/v1/orders/'.$work['order']['id'].'/payment-reservations')->assertOk()->assertJsonPath('data.reserved_amount', '35.0000')->assertJsonPath('data.initial_pending', false)->assertJsonFragment(['account_id' => $a, 'amount' => '10.0000'])->assertJsonFragment(['account_id' => $b, 'amount' => '25.0000'])->assertJsonMissingPath('data.reference');
        $body['idempotency_key'] = (string) Str::uuid();
        $body['payments'] = [['payment_method_id' => $cash['id'], 'method_revision' => 1, 'amount' => '30', 'received_amount' => '30', 'account_id' => $b]];
        $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', $body)->assertConflict();
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request, 'reject'))->assertOk();
        $this->getJson('/api/v1/orders/'.$work['order']['id'].'/payment-reservations')->assertOk()->assertJsonPath('data.reserved_amount', '0.0000')->assertJsonCount(0, 'data.accounts');
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('cash_movements', 1);
    }

    public function test_collectors_only_receive_aggregate_holds_and_never_another_tenant_or_private_proof(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $request = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $this->payload($work, $method))->assertCreated()->json('data');
        $collector = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $role = Role::create(['name' => 'Cobro sin verificador', 'is_owner' => false]);
            $role->permissions()->attach(DB::table('permissions')->where('key', 'sales.collect')->value('id'), ['tenant_id' => $owner->tenant_id]);

            return User::factory()->create(['role_id' => $role->id, 'all_branches' => true, 'password' => $owner->password]);
        });
        Auth::forgetGuards();
        $this->actingAs($collector, 'web');
        $this->getJson('/api/v1/orders/'.$work['order']['id'].'/payment-reservations')->assertOk()->assertExactJson(['data' => ['pending_count' => 1, 'reserved_amount' => '100.0100', 'currency' => 'COP', 'initial_pending' => true, 'accounts' => []]]);
        $this->getJson('/api/v1/payment-verifications/'.$request['id'])->assertForbidden();
        $this->owner('other-reservations@example.test');
        $this->getJson('/api/v1/orders/'.$work['order']['id'].'/payment-reservations')->assertNotFound();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_operational_payment_indicators_do_not_expose_financial_details_to_order_only_staff(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $request = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $this->payload($work, $method))->assertCreated()->json('data');
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request, 'reject'))->assertOk();
        $this->getJson('/api/v1/orders/'.$work['order']['id'])->assertOk()->assertJsonPath('data.payment_indicators', ['pending_count' => 0, 'latest_request_status' => 'rejected']);
        $staff = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $role = Role::create(['name' => 'Solo pedidos', 'is_system' => false]);
            $role->permissions()->attach(DB::table('permissions')->where('key', 'orders.view')->value('id'), ['tenant_id' => $owner->tenant_id]);

            return User::factory()->create(['role_id' => $role->id, 'all_branches' => true, 'password' => $owner->password]);
        });
        Auth::forgetGuards();
        $this->actingAs($staff, 'web');
        $this->getJson('/api/v1/orders/'.$work['order']['id'])->assertOk()->assertJsonMissingPath('data.payment_indicators');
        $this->getJson('/api/v1/orders')->assertOk()->assertJsonMissingPath('data.0.payment_indicators');
        $this->owner('isolated-indicators@example.test');
        $this->getJson('/api/v1/orders/'.$work['order']['id'])->assertNotFound();
        $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_payment_updates_resume_from_cursor_without_private_details_or_foreign_tenants(): void
    {
        $owner = $this->owner();
        $work = $this->work($owner);
        $method = $this->verificationMethod();
        $url = '/api/v1/payment-verifications/updates?branch_id='.$work['order']['branch_id'];
        $cursor = $this->getJson($url)->assertOk()->assertJsonCount(0, 'data')->json('cursor');
        $root = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $this->payload($work, $method))->assertCreated()->json('data');
        $first = $this->getJson($url.'&cursor='.$cursor)->assertOk()->assertJsonPath('pending_count', 1)->assertJsonCount(1, 'data')->assertJsonPath('data.0.order_id', $work['order']['id'])->assertJsonMissingPath('data.0.amount')->assertJsonMissingPath('data.0.summary');
        $cursor = $first->json('cursor');
        $this->postJson('/api/v1/payment-verifications/'.$root['id'].'/resolve', $this->decision($root, 'reject'))->assertOk();
        $this->getJson($url.'&cursor='.$cursor)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.action', 'rejected')->assertJsonPath('pending_count', 0);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
        $this->owner('isolated-feed@example.test');
        $this->getJson($url.'&cursor=0')->assertNotFound();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_payment_updates_page_all_events_without_skipping_decisions(): void
    {
        $owner = $this->owner();
        $work = $this->work($owner);
        $method = $this->verificationMethod();
        for ($i = 0; $i < 11; $i++) {
            $root = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $this->payload($work, $method))->assertCreated()->json('data');
            $this->postJson('/api/v1/payment-verifications/'.$root['id'].'/resolve', $this->decision($root, 'cancel'))->assertOk();
        }
        $url = '/api/v1/payment-verifications/updates?branch_id='.$work['order']['branch_id'];
        $first = $this->getJson($url.'&cursor=0')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('has_more', true);
        $last = $this->getJson($url.'&cursor='.$first->json('cursor'))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('has_more', false);
        $ids = [...array_column($first->json('data'), 'id'), ...array_column($last->json('data'), 'id')];
        $this->assertCount(22, array_unique($ids));
        $this->getJson($url.'&cursor='.$last->json('cursor'))->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('pending_count', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_payment_updates_permissions_and_requester_ownership_are_enforced(): void
    {
        $owner = $this->owner();
        $work = $this->work($owner);
        $method = $this->verificationMethod();
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $this->payload($work, $method))->assertCreated();
        foreach ([['payments.verification.request'], ['orders.view']] as $permissions) {
            $staff = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner, $permissions) {
                $role = Role::create(['name' => 'Avisos '.Str::uuid(), 'is_system' => false]);
                $role->permissions()->attach(DB::table('permissions')->whereIn('key', $permissions)->pluck('id'), ['tenant_id' => $owner->tenant_id]);

                return User::factory()->create(['role_id' => $role->id, 'is_active' => true, 'all_branches' => true, 'password' => $owner->password]);
            });
            Auth::forgetGuards();
            $this->actingAs($staff, 'web');
            $response = $this->getJson('/api/v1/payment-verifications/updates?branch_id='.$work['order']['branch_id'].'&cursor=0');
            if ($permissions === ['orders.view']) {
                $response->assertForbidden();
            } else {
                $response->assertOk()->assertExactJson(['data' => [], 'cursor' => 0, 'has_more' => false, 'pending_count' => 0]);
            }
        }
        $this->assertDatabaseCount('payments', 0);
    }
}
