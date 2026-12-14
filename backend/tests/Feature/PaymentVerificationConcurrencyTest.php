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
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class PaymentVerificationConcurrencyTest extends SqlConcurrencyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireSql();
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

    private function job(User $owner, string $operation, int $resource, array $data): array
    {
        return ['operation' => $operation, 'actor_id' => $owner->id, 'resource_id' => $resource, 'data' => $data];
    }

    private function oneWinner(array $results): void
    {
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
    }

    public function test_verification_request_and_direct_payment_race_never_leave_both_active(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod(['verification_requirement' => 'optional']);
        $work = $this->work($owner);
        $cash = $this->payload($work, $method);
        unset($cash['payment_method_id'],$cash['method_revision']);
        $results = $this->race([$this->job($owner, 'payment.verification.create', $work['order']['id'], $this->payload($work, $method)), $this->job($owner, 'sale.collect', $work['order']['id'], $cash)]);
        $this->oneWinner($results);
        $pending = DB::table('payment_verification_requests')->where('status', 'pending')->count();
        $this->assertSame(1, $pending + DB::table('sales')->count());
        $this->assertSame(1 - $pending, DB::table('payments')->count());
    }

    public function test_verification_approve_reject_race_and_exact_replay_have_one_financial_result(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $request = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $this->payload($work, $method))->assertCreated()->json('data');
        $jobs = [$this->job($owner, 'payment.verification.resolve', $request['id'], $this->decision($request)), $this->job($owner, 'payment.verification.resolve', $request['id'], $this->decision($request, 'reject'))];
        $results = $this->race($jobs);
        $this->oneWinner($results);
        $winner = $results[0]['accepted'] ? $jobs[0] : $jobs[1];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $approved = $winner['data']['action'] === 'approve';
        $this->assertSame($approved ? 1 : 0, DB::table('payments')->count());
        $this->assertSame(2, DB::table('payment_verification_events')->count());
    }

    public function test_verification_request_and_cash_close_race_do_not_strand_a_pending_request(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $results = $this->race([$this->job($owner, 'payment.verification.create', $work['order']['id'], $this->payload($work, $method)), $this->job($owner, 'cash.close', $work['session']['id'], ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'counted_amount' => '0'])]);
        $this->oneWinner($results);
        $pending = DB::table('payment_verification_requests')->where('status', 'pending')->count();
        $this->assertSame($pending ? 'open' : 'closed', DB::table('cash_sessions')->where('id', $work['session']['id'])->value('status'));
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_pending_installment_and_full_refund_race_cannot_close_a_reserved_account(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $cash = collect($this->getJson('/api/v1/payment-methods')->assertOk()->json('data'))->firstWhere('code', 'cash');
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $cash, ['payment_amount' => '20.01', 'received_amount' => '20.01']))->assertCreated()->json('data');
        $request = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '80', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'payments' => [['payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'amount' => '30', 'received_amount' => '30', 'reference' => 'ABONO']]];
        $refund = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'reason' => 'Cerrar cuenta por devolucion'];
        $jobs = [$this->job($owner, 'payment.verification.add', $sale['id'], $request), $this->job($owner, 'sale.refund', $sale['id'], $refund)];
        $results = $this->race($jobs);
        $this->oneWinner($results);
        $pending = DB::table('payment_verification_requests')->where('status', 'pending')->count();
        $this->assertSame($pending ? 'partially_paid' : 'refunded', DB::table('sales')->where('id', $sale['id'])->value('status'));
        $this->assertSame(1, DB::table('payments')->count());
        $this->assertSame($pending ? 0 : 1, DB::table('sale_refunds')->count());
        $winner = $results[0]['accepted'] ? $jobs[0] : $jobs[1];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
    }
}
