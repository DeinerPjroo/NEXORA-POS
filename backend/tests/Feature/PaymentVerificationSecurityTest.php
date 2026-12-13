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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentVerificationSecurityTest extends TestCase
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

    public function test_verification_branch_and_action_permissions_cannot_be_bypassed(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $request = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $this->payload($work, $method))->assertCreated()->json('data');
        $employee = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $role = Role::create(['name' => 'Cajero limitado', 'is_owner' => false]);
            foreach (['sales.collect', 'payments.verification.request'] as $permission) {
                DB::table('role_permission')->insert(['tenant_id' => $owner->tenant_id, 'role_id' => $role->id, 'permission_id' => DB::table('permissions')->where('key', $permission)->value('id')]);
            }

            return User::factory()->create(['tenant_id' => $owner->tenant_id, 'role_id' => $role->id, 'all_branches' => false, 'password' => $owner->password]);
        });
        Auth::forgetGuards();
        $this->actingAs($employee, 'web');
        $this->getJson('/api/v1/payment-verifications')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/payment-verifications/'.$request['id'])->assertNotFound();
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $this->payload($work, $method))->assertNotFound();
        DB::table('employee_branches')->insert(['tenant_id' => $owner->tenant_id, 'user_id' => $employee->id, 'branch_id' => $work['order']['branch_id']]);
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request))->assertForbidden();
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request, 'cancel'))->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_verification_changed_order_or_method_never_silently_changes_a_pending_command(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $url = '/api/v1/orders/'.$work['order']['id'].'/payment-verifications';
        $request = $this->postJson($url, $this->payload($work, $method))->assertCreated()->json('data');
        DB::table('orders')->where('id', $work['order']['id'])->update(['revision' => 2]);
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request))->assertConflict();
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request, 'cancel'))->assertOk();
        $request = $this->postJson($url, $this->payload($work, $method, ['order_revision' => 2]))->assertCreated()->json('data');
        DB::table('payment_methods')->where('id', $method['id'])->update(['is_active' => false, 'revision' => 2]);
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request))->assertConflict();
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('payment_verification_requests', ['id' => $request['id'], 'status' => 'pending', 'revision' => 1]);
        $stored = DB::table('payment_verification_requests')->where('id', $request['id'])->value('command');
        $this->assertStringNotContainsString('REF-001', $stored);
        $this->getJson('/api/v1/payment-verifications/'.$request['id'])->assertOk()->assertJsonMissingPath('data.command')->assertJsonMissingPath('data.financial_key');
    }

    public function test_verification_pending_proof_cannot_be_reused_by_another_request_or_direct_payment(): void
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $method = $this->verificationMethod(['evidence_requirement' => 'optional']);
        $work = $this->work($owner);
        $cash = collect($this->getJson('/api/v1/payment-methods')->assertOk()->json('data'))->firstWhere('code', 'cash');
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $cash, ['payment_amount' => '20.01', 'received_amount' => '20.01']))->assertCreated()->json('data');
        $capture = $this->postJson('/api/v1/payment-captures', ['idempotency_key' => (string) Str::uuid(), 'order_id' => $work['order']['id'], 'order_revision' => 2, 'cash_session_id' => $work['session']['id'], 'payment_method_id' => $method['id'], 'method_revision' => 1, 'amount' => '40'])->assertCreated()->json('data');
        $photo = $this->photo($capture);
        $body = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '80', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'payments' => [['payment_method_id' => $method['id'], 'method_revision' => 1, 'amount' => '40', 'received_amount' => '40', 'reference' => 'PHOTO-REF', 'evidence_id' => $photo['id']]]];
        $url = '/api/v1/sales/'.$sale['id'].'/payment-verifications';
        $request = $this->postJson($url, $body)->assertCreated()->json('data');
        $body['idempotency_key'] = (string) Str::uuid();
        $this->postJson($url, $body)->assertConflict();
        $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', $body)->assertConflict();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('payment_evidence_links', 0);
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request))->assertOk();
        $this->assertDatabaseCount('payments',2);
        $this->assertDatabaseCount('payment_evidence_links',1);
    }
}
