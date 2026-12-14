<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Sales\PaymentMethodPolicy;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentVerificationTest extends TestCase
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

    public function test_operational_report_keeps_pending_rejections_times_and_capture_separate_from_money(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 12:00:00', config('app.timezone')));
        $owner = $this->owner();
        $method = $this->verificationMethod(['evidence_requirement' => 'required']);
        $work = $this->work($owner);
        $capture = $this->capture($work, $method);
        $proof = $this->photo($capture);
        $body = $this->payload($work, $method, ['evidence_id' => $proof['id']]);
        $request = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $body)->assertCreated()->json('data');
        $this->travel(120)->seconds();
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request, 'reject'))->assertOk();
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', [...$body, 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $url = '/api/v1/finance/payment-operations?from=2026-12-14&to=2026-12-14';
        $report = $this->getJson($url)->assertOk()->assertJsonPath('data.count', 2)->assertJsonPath('data.sections.0.rows.0.1', 'Rechazadas')->assertJsonPath('data.sections.0.rows.0.5', '120.00')->assertJsonPath('data.sections.0.rows.1.1', 'Pendientes')->assertJsonPath('data.sections.0.rows.1.5', 'No disponible')->assertJsonPath('data.sections.2.rows.0.0', 'Carga desde caja')->assertJsonPath('data.sections.2.rows.0.1', '1')->assertJsonPath('data.sections.3.rows.0.0', '0')->assertJsonMissingPath('data.spreadsheet_base64');
        $this->assertStringNotContainsString($capture['public_id'], $report->getContent());
        $this->getJson(str_replace('payment-operations?', 'payment-operations/report?', $url))->assertOk()->assertJsonCount(4, 'sections')->assertJsonPath('count', 2)->assertJsonMissingPath('command');
        $this->getJson($url.'&employee_name=Ana')->assertOk()->assertJsonPath('data.count', 2);
        $this->getJson($url.'&employee_name='.rawurlencode('%'))->assertOk()->assertJsonPath('data.count', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseHas('cash_sessions', ['id' => $work['session']['id'], 'expected_amount' => '0.0000', 'revision' => 1]);
        $role = app(TenantContext::class)->run($owner->tenant_id, fn () => Role::create(['name' => 'Solo informes', 'is_system' => false]));
        $role->permissions()->attach(DB::table('permissions')->where('key', 'payments.reports.view')->pluck('id'), ['tenant_id' => $owner->tenant_id]);
        $staff = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role_id' => $role->id, 'all_branches' => true]);
        $this->actingAs($staff)->getJson($url)->assertForbidden();
        $foreign = $this->owner('foreign-operation-report@example.test');
        $this->getJson($url)->assertOk()->assertJsonPath('data.count', 0)->assertJsonCount(0, 'data.sections.2.rows');
        $this->getJson($url.'&branch_id='.$work['order']['branch_id'])->assertNotFound();
        $this->travelBack();
    }

    public function test_explicit_tip_allocations_survive_pending_approval_partial_and_full_refunds(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $this->putJson('/api/v1/sales/settings', ['revision' => 2, 'confirmed' => true, 'tax_mode' => 'none', 'tax_name' => 'Sin impuesto', 'tax_rate' => '0', 'tip_enabled' => true, 'tip_tax_mode' => 'excluded'])->assertOk();
        $cash = $this->getJson('/api/v1/payment-methods')->json('data.0');
        $body = $this->payload($work, $cash, ['settings_revision' => 3, 'tip_amount' => '10', 'tip_confirmed' => true, 'tip_allocation_enabled' => true, 'tip_allocation_amount' => '5', 'expected_total' => '110.01', 'payment_amount' => '20', 'received_amount' => '20']);
        $url = '/api/v1/orders/'.$work['order']['id'].'/collect';
        $missing = $body;
        unset($missing['tip_allocation_amount']);
        $this->postJson($url, $missing)->assertUnprocessable();
        $this->postJson($url, [...$body, 'tip_allocation_enabled' => false])->assertUnprocessable();
        $this->postJson($url, [...$body, 'payment_amount' => '110.01', 'received_amount' => '110.01', 'tip_allocation_amount' => '0'])->assertConflict();
        $this->postJson($url, [...$body, 'tip_allocation_amount' => '11'])->assertConflict();
        $this->assertDatabaseCount('sales', 0);
        $sale = $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.tip_allocation_enabled', true)->assertJsonPath('data.payments.0.tip_allocation_amount', '5.0000')->json('data');
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.id', $sale['id']);
        $add = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '90.01', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'payments' => [['payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'amount' => '90.01', 'received_amount' => '90.01', 'reference' => 'TIP-TEST', 'tip_allocation_amount' => '5']]];
        $request = $this->postJson('/api/v1/sales/'.$sale['id'].'/payment-verifications', $add)->assertCreated()->json('data');
        $refund = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_refundable' => '20', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'reason' => 'Propina devuelta explicitamente', 'refunds' => [['payment_id' => $sale['payments'][0]['id'], 'amount' => '6', 'tip_allocation_amount' => '2']]];
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refunds', [...$refund, 'refunds' => [['payment_id' => $sale['payments'][0]['id'], 'amount' => '6', 'tip_allocation_amount' => '6']]])->assertUnprocessable();
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refunds', $refund)->assertOk()->assertJsonPath('data.refunds.0.tip_allocation_amount', '2.0000');
        $decision = $this->decision($request);
        $resolved = $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $decision)->assertOk()->json('data');
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $decision)->assertOk();
        $current = $this->getJson('/api/v1/sales/'.$sale['id'])->assertOk()->assertJsonPath('data.payments.1.tip_allocation_amount', '5.0000')->json('data');
        $full = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $current['revision'], 'cash_session_id' => $work['session']['id'], 'cash_revision' => 4, 'reason' => 'Devolver todo el remanente', 'refund_reference' => 'TIP-FULL'];
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', $full)->assertOk()->assertJsonPath('data.status', 'refunded');
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', $full)->assertOk();
        $tips = DB::table('sale_refunds')->where('sale_id', $sale['id'])->pluck('tip_allocation_amount');
        $this->assertSame('10.0000', $tips->reduce(fn ($sum, $tip) => bcadd($sum, $tip, 4), '0'));
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('sale_refunds', 3);
        $summary = $this->getJson('/api/v1/cash/sessions/'.$work['session']['id'].'/settlement')->assertOk()->json('data.methods');
        $rows = collect($summary)->keyBy('kind');
        $this->assertSame('5.0000', $rows['cash']['tips']['applied_known']);
        $this->assertSame('5.0000', $rows['cash']['tips']['refunded_known']);
        $this->assertSame('0.0000', $rows['cash']['tips']['net_known']);
    }

    public function test_initial_verified_split_keeps_explicit_tip_and_cannot_disable_it_in_installments(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $this->putJson('/api/v1/sales/settings', ['revision' => 2, 'confirmed' => true, 'tax_mode' => 'none', 'tax_name' => 'Sin impuesto', 'tax_rate' => '0', 'tip_enabled' => true, 'tip_tax_mode' => 'excluded'])->assertOk();
        $body = $this->payload($work, $method, ['settings_revision' => 3, 'tip_amount' => '10', 'tip_confirmed' => true, 'tip_allocation_enabled' => true, 'tip_allocation_amount' => '10', 'expected_total' => '110.01', 'payment_amount' => '55.01', 'received_amount' => '55.01', 'split_count' => 2, 'account_number' => 1]);
        $request = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $body)->assertCreated()->json('data');
        $this->assertDatabaseCount('sales', 0);
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request))->assertOk();
        $sale = $this->getJson('/api/v1/sales/'.DB::table('sales')->value('id'))->assertOk()->assertJsonPath('data.tip_allocation_enabled', true)->assertJsonPath('data.payments.0.tip_allocation_amount', '10.0000')->json('data');
        $cash = $this->getJson('/api/v1/payment-methods')->json('data.0');
        $add = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '55', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'payments' => [['payment_method_id' => $cash['id'], 'method_revision' => $cash['revision'], 'account_id' => $sale['accounts'][1]['id'], 'amount' => '55', 'received_amount' => '55', 'tip_allocation_amount' => '0']]];
        $url = '/api/v1/sales/'.$sale['id'].'/payments';
        $this->postJson($url, [...$add, 'tip_allocation_enabled' => false])->assertUnprocessable();
        $missing = $add;
        unset($missing['payments'][0]['tip_allocation_amount']);
        $this->postJson($url, $missing)->assertUnprocessable();
        $this->postJson($url, $add)->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.payments.1.tip_allocation_amount', '0.0000');
        $this->assertDatabaseCount('payments', 2);
    }

    public function test_verification_pending_is_not_money_and_approval_replays_exactly_once(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $method))->assertUnprocessable();
        $body = $this->payload($work, $method);
        $url = '/api/v1/orders/'.$work['order']['id'].'/payment-verifications';
        $request = $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonMissingPath('data.command')->json('data');
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.id', $request['id']);
        foreach (['sales', 'payments', 'cash_movements', 'sale_loyalty_snapshots', 'sale_commission_snapshots'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->postJson($url, $this->payload($work, $method))->assertConflict();
        $this->postJson('/api/v1/cash/sessions/'.$work['session']['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'counted_amount' => '0'])->assertConflict();
        $resolve = '/api/v1/payment-verifications/'.$request['id'].'/resolve';
        $decision = $this->decision($request);
        $this->postJson($resolve, $decision)->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson($resolve, $decision)->assertOk();
        $this->postJson($resolve, $this->decision($request))->assertConflict();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseHas('payments', ['verification_request_id' => $request['id']]);
        $this->assertDatabaseCount('payment_verification_events', 2);
    }

    public function test_verification_rejection_and_cancellation_release_holds_without_money(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $url = '/api/v1/orders/'.$work['order']['id'].'/payment-verifications';
        $request = $this->postJson($url, $this->payload($work, $method))->assertCreated()->json('data');
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request, 'reject'))->assertOk()->assertJsonPath('data.status', 'rejected');
        $request = $this->postJson($url, $this->payload($work, $method))->assertCreated()->json('data');
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request, 'cancel'))->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->postJson('/api/v1/cash/sessions/'.$work['session']['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'counted_amount' => '0'])->assertOk();
    }

    public function test_verification_second_actor_permissions_branch_and_tenant_are_enforced(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod(['verification_separate_approver' => true]);
        $work = $this->work($owner);
        $request = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $this->payload($work, $method))->assertCreated()->json('data');
        $url = '/api/v1/payment-verifications/'.$request['id'].'/resolve';
        $this->postJson($url, $this->decision($request))->assertForbidden();
        $other = $this->owner('other-verification@example.test');
        $this->getJson('/api/v1/payment-verifications/'.$request['id'])->assertNotFound();
        $this->postJson($url, $this->decision($request))->assertNotFound();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_verification_approval_audit_failure_rolls_back_financial_and_decision_rows(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $request = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $this->payload($work, $method))->assertCreated()->json('data');
        $decision = $this->decision($request);
        $auditEvent = 'eloquent.creating: '.AuditLog::class;
        $dispatcher = AuditLog::getEventDispatcher();
        $originalListeners = $dispatcher->getRawListeners()[$auditEvent] ?? [];
        AuditLog::creating(function ($entry) {
            if ($entry->action === 'payment.verification.approved') {
                throw new \RuntimeException('Simulated verification audit failure');
            }
        });
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $decision)->assertStatus(500);
        $dispatcher->forget($auditEvent);
        foreach ($originalListeners as $listener) {
            $dispatcher->listen($auditEvent, $listener);
        }
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('payment_verification_requests', ['id' => $request['id'], 'status' => 'pending', 'revision' => 1]);
        $this->assertDatabaseCount('payment_verification_events', 1);
        $this->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $decision)->assertOk();
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_verification_existing_sale_holds_bound_mixed_batches_and_use_fresh_revisions(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod();
        $work = $this->work($owner);
        $cash = collect($this->getJson('/api/v1/payment-methods')->assertOk()->json('data'))->firstWhere('code', 'cash');
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $cash, ['payment_amount' => '20.01', 'received_amount' => '20.01']))->assertCreated()->json('data');
        $body = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '80', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'payments' => [['payment_method_id' => $cash['id'], 'method_revision' => $cash['revision'], 'amount' => '20', 'received_amount' => '20'], ['payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'amount' => '20', 'received_amount' => '20', 'reference' => 'REF-A']]];
        $url = '/api/v1/sales/'.$sale['id'].'/payment-verifications';
        $a = $this->postJson($url, $body)->assertCreated()->json('data');
        $body['idempotency_key'] = (string) Str::uuid();
        $body['payments'] = [['payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'amount' => '40', 'received_amount' => '40', 'reference' => 'REF-B']];
        $b = $this->postJson($url, $body)->assertCreated()->json('data');
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('cash_movements', 1);
        $overflow = [...$body, 'idempotency_key' => (string) Str::uuid(), 'payments' => [['payment_method_id' => $cash['id'], 'method_revision' => $cash['revision'], 'amount' => '1', 'received_amount' => '1']]];
        $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', $overflow)->assertConflict();
        $body['idempotency_key'] = (string) Str::uuid();
        $body['payments'][0]['amount'] = '1';
        $body['payments'][0]['received_amount'] = '1';
        $this->postJson($url, $body)->assertConflict();
        $this->postJson('/api/v1/payment-verifications/'.$a['id'].'/resolve', $this->decision($a))->assertOk();
        $this->postJson('/api/v1/payment-verifications/'.$b['id'].'/resolve', $this->decision($b))->assertOk();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payments', 4);
        $this->assertDatabaseCount('cash_movements', 2);
        $this->assertDatabaseHas('sales', ['id' => $sale['id'], 'status' => 'paid']);
        $this->assertDatabaseHas('cash_sessions', ['id' => $work['session']['id'], 'expected_amount' => '40.0100']);
    }

    public function test_verification_other_authorized_employee_can_approve_without_impersonating_creator(): void
    {
        $owner = $this->owner();
        $method = $this->verificationMethod(['verification_separate_approver' => true]);
        $work = $this->work($owner);
        $request = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/payment-verifications', $this->payload($work, $method))->assertCreated()->json('data');
        $reviewer = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $role = Role::create(['name' => 'Supervisor de pagos', 'is_owner' => false]);
            foreach (['payments.verification.view', 'payments.verification.approve', 'sales.collect'] as $permission) {
                DB::table('role_permission')->insert(['tenant_id' => $owner->tenant_id, 'role_id' => $role->id, 'permission_id' => DB::table('permissions')->where('key', $permission)->value('id')]);
            }

            return User::factory()->create(['tenant_id' => $owner->tenant_id, 'role_id' => $role->id, 'all_branches' => true, 'password' => $owner->password]);
        });
        Auth::forgetGuards();
        $this->actingAs($reviewer, 'web')->postJson('/api/v1/payment-verifications/'.$request['id'].'/resolve', $this->decision($request))->assertOk();
        $this->assertDatabaseHas('payments', ['verification_request_id' => $request['id'], 'actor_id' => $reviewer->id]);
        $this->assertDatabaseHas('payment_verification_requests', ['id' => $request['id'], 'created_by' => $owner->id, 'resolved_by' => $reviewer->id]);
    }

    public function test_pending_installment_survives_partial_refund_but_blocks_full_closure(): void
    {
        $owner = $this->owner();
        $work = $this->work($owner);
        $method = $this->verificationMethod();
        $cash = collect($this->getJson('/api/v1/payment-methods')->assertOk()->json('data'))->firstWhere('code', 'cash');
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $cash, ['payment_amount' => '20.01', 'received_amount' => '20.01']))->assertCreated()->json('data');
        $pending = $this->postJson('/api/v1/sales/'.$sale['id'].'/payment-verifications', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '80', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'payments' => [['payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'amount' => '30', 'received_amount' => '30', 'reference' => 'ABONO-PENDIENTE']]])->assertCreated()->json('data');
        $full = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'reason' => 'Cerrar cuenta de prueba'];
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', $full)->assertConflict();
        $this->assertDatabaseCount('sale_refunds', 0);
        $this->assertDatabaseCount('cash_movements', 1);
        $partial = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_refundable' => '20.01', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'reason' => 'Devolver parte del pago recibido', 'refunds' => [['payment_id' => $sale['payments'][0]['id'], 'amount' => '5']]];
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refunds', $partial)->assertOk()->assertJsonPath('data.balance_due', '80.0000')->assertJsonPath('data.net_paid_amount', '15.0100');
        $this->postJson('/api/v1/payment-verifications/'.$pending['id'].'/resolve', $this->decision($pending))->assertOk();
        $fresh = $this->getJson('/api/v1/sales/'.$sale['id'])->assertOk()->assertJsonPath('data.balance_due', '50.0000')->assertJsonPath('data.net_paid_amount', '45.0100')->json('data');
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('sale_refunds', 1);
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', [...$full, 'sale_revision' => $fresh['revision'], 'cash_revision' => 4, 'refund_references' => [['payment_id' => $fresh['payments'][1]['id'], 'reference' => 'DEV-ABONO']]])->assertOk()->assertJsonPath('data.status', 'refunded')->assertJsonPath('data.balance_due', '0.0000');
    }

    public function test_three_method_verified_batch_keeps_evidence_through_partial_and_full_refunds(): void
    {
        $owner = $this->owner();
        $work = $this->work($owner);
        $bank = $this->verificationMethod(['evidence_requirement' => 'required']);
        $card = $this->method(['code' => 'card', 'name' => 'Datafono', 'configuration' => [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'verification_requirement' => 'required', 'evidence_requirement' => 'required']]);
        $cash = collect($this->getJson('/api/v1/payment-methods')->assertOk()->json('data'))->firstWhere('code', 'cash');
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $cash, ['payment_amount' => '20.01', 'received_amount' => '20.01']))->assertCreated()->json('data');
        $order = $this->getJson('/api/v1/orders/'.$work['order']['id'])->assertOk()->json('data');
        $lines = [];
        foreach ([[$bank, '30'], [$card, '50']] as [$method, $amount]) {
            $capture = $this->postJson('/api/v1/payment-captures', ['idempotency_key' => (string) Str::uuid(), 'order_id' => $order['id'], 'order_revision' => $order['revision'], 'cash_session_id' => $work['session']['id'], 'payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'amount' => $amount])->assertCreated()->json('data');
            $proof = $this->photo($capture);
            $lines[] = ['payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'amount' => $amount, 'received_amount' => $amount, 'reference' => 'DEMO-'.$method['code'], 'evidence_id' => $proof['id']];
        }
        $pending = $this->postJson('/api/v1/sales/'.$sale['id'].'/payment-verifications', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '80', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'payments' => $lines])->assertCreated()->json('data');
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('payment_evidence_links', 0);
        $this->getJson('/api/v1/cash/sessions/'.$work['session']['id'].'/settlement')->assertOk()->assertJsonPath('data.pending_verification.amount', '80.0000')->assertJsonPath('data.physical.recorded_expected', '20.0100')->assertJsonCount(1, 'data.methods');
        $approval = $this->decision($pending);
        $this->postJson('/api/v1/payment-verifications/'.$pending['id'].'/resolve', $approval)->assertOk();
        $this->postJson('/api/v1/payment-verifications/'.$pending['id'].'/resolve', $approval)->assertOk();
        $paid = $this->getJson('/api/v1/sales/'.$sale['id'])->assertOk()->assertJsonPath('data.balance_due', '0.0000')->assertJsonPath('data.net_paid_amount', '100.0100')->json('data');
        $this->assertDatabaseCount('payments', 3);
        $this->assertDatabaseCount('payment_evidence_links', 2);
        $partial = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $paid['revision'], 'expected_refundable' => '100.01', 'cash_session_id' => $work['session']['id'], 'cash_revision' => 4, 'reason' => 'Devolucion parcial mixta', 'refunds' => [['payment_id' => $paid['payments'][1]['id'], 'amount' => '10', 'reference' => 'DEV-BANK'], ['payment_id' => $paid['payments'][2]['id'], 'amount' => '5', 'reference' => 'DEV-CARD']]];
        $fresh = $this->postJson('/api/v1/sales/'.$sale['id'].'/refunds', $partial)->assertOk()->assertJsonPath('data.net_paid_amount', '85.0100')->assertJsonPath('data.balance_due', '0.0000')->json('data');
        $full = ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $fresh['revision'], 'cash_session_id' => $work['session']['id'], 'cash_revision' => 6, 'reason' => 'Devolver todo el remanente', 'refund_references' => [['payment_id' => $paid['payments'][1]['id'], 'reference' => 'FINAL-BANK'], ['payment_id' => $paid['payments'][2]['id'], 'reference' => 'FINAL-CARD']]];
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', $full)->assertOk()->assertJsonPath('data.status', 'refunded')->assertJsonPath('data.refunded_amount', '100.0100')->assertJsonPath('data.net_paid_amount', '0.0000');
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', $full)->assertOk();
        $this->assertDatabaseCount('payments', 3);
        $this->assertDatabaseCount('sale_refunds', 5);
        $this->getJson('/api/v1/finance/payments?method_kind=non_cash')->assertOk()->assertJsonPath('data.0.evidence_id', $lines[1]['evidence_id'])->assertJsonPath('data.0.administratively_verified', true);
        $reader = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $role = Role::create(['name' => 'Solo historial', 'is_system' => false]);
            $role->permissions()->attach(DB::table('permissions')->where('key', 'sales.view')->pluck('id'), ['tenant_id' => $owner->tenant_id]);

            return User::factory()->create(['role_id' => $role->id, 'all_branches' => true]);
        });
        $this->actingAs($reader)->getJson('/api/v1/finance/payments?method_kind=non_cash')->assertOk()->assertJsonPath('data.0.evidence_id', null)->assertJsonPath('data.0.recorded_by_id', null);
        $this->getJson('/api/v1/payment-evidence/'.$lines[1]['evidence_id'])->assertForbidden();
        $this->actingAs($owner);
        $this->assertDatabaseCount('payment_evidence_links', 2);
        $this->assertDatabaseHas('cash_sessions', ['id' => $work['session']['id'], 'expected_amount' => '0.0000']);
        $this->getJson('/api/v1/cash/sessions/'.$work['session']['id'].'/settlement')->assertOk()->assertJsonPath('data.physical.matches_ledger', true)->assertJsonPath('data.pending_verification.count', 0)->assertJsonCount(3, 'data.methods')->assertJsonPath('data.methods.0.net', '0.0000');
    }

    public function test_cash_settlement_preserves_closed_posting_session_when_refunded_in_a_later_session(): void
    {
        $owner = $this->owner();
        $work = $this->work($owner);
        $cash = collect($this->getJson('/api/v1/payment-methods')->assertOk()->json('data'))->firstWhere('code', 'cash');
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $cash))->assertCreated()->json('data');
        $this->postJson('/api/v1/cash/sessions/'.$work['session']['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'counted_amount' => '100.01'])->assertOk();
        $later = $this->postJson('/api/v1/cash/registers/'.$work['session']['cash_register_id'].'/open', ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '100.01', 'currency' => 'COP'])->assertCreated()->json('data');
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refunds', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_refundable' => '100.01', 'cash_session_id' => $later['id'], 'cash_revision' => 1, 'reason' => 'Devolucion en una sesion posterior', 'refunds' => [['payment_id' => $sale['payments'][0]['id'], 'amount' => '10']]])->assertOk();
        $this->getJson('/api/v1/cash/sessions/'.$work['session']['id'].'/settlement')->assertOk()->assertJsonPath('data.methods.0.applied', '100.0100')->assertJsonPath('data.methods.0.refunded', '0.0000')->assertJsonPath('data.methods.0.net', '100.0100')->assertJsonPath('data.physical.recorded_expected', '100.0100')->assertJsonPath('data.physical.difference', '0.0000');
        $this->getJson('/api/v1/cash/sessions/'.$later['id'].'/settlement')->assertOk()->assertJsonPath('data.methods.0.applied', '0.0000')->assertJsonPath('data.methods.0.refunded', '10.0000')->assertJsonPath('data.methods.0.net', '-10.0000')->assertJsonPath('data.physical.recorded_expected', '90.0100')->assertJsonPath('data.physical.matches_ledger', true);
        $this->owner('other-settlement@example.test');
        $this->getJson('/api/v1/cash/sessions/'.$later['id'].'/settlement')->assertNotFound();
    }

    public function test_collection_classification_does_not_change_old_session_after_later_mixed_payment(): void
    {
        $owner = $this->owner();
        $work = $this->work($owner);
        $cash = collect($this->getJson('/api/v1/payment-methods')->json('data'))->firstWhere('code', 'cash');
        $bank = $this->method();
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $cash, ['payment_amount' => '20', 'received_amount' => '20']))->assertCreated()->json('data');
        $path = '/api/v1/cash/sessions/'.$work['session']['id'].'/settlement';
        $before = $this->getJson($path)->assertOk()->assertJsonPath('data.collections.applied', '20.0000')->assertJsonPath('data.collections.partial.payment_count', 1)->assertJsonPath('data.collections.mixed.payment_count', 0)->json('data.collections');
        $this->postJson('/api/v1/cash/sessions/'.$work['session']['id'].'/close', ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'counted_amount' => '20'])->assertOk();
        $later = $this->postJson('/api/v1/cash/registers/'.$work['session']['cash_register_id'].'/open', ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '0', 'currency' => 'COP'])->assertCreated()->json('data');
        $paid = $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $sale['revision'], 'expected_balance' => '80.01', 'cash_session_id' => $later['id'], 'cash_revision' => 1, 'payments' => [['payment_method_id' => $bank['id'], 'method_revision' => 1, 'amount' => '80.01', 'received_amount' => '80.01', 'reference' => 'ABONO-OTRA-CAJA']]])->assertOk()->json('data');
        $this->assertSame($before, $this->getJson($path)->assertOk()->json('data.collections'));
        $laterPath = '/api/v1/cash/sessions/'.$later['id'].'/settlement';
        $this->getJson($laterPath)->assertOk()->assertJsonPath('data.collections.applied', '80.0100')->assertJsonPath('data.collections.partial.payment_count', 0)->assertJsonPath('data.collections.mixed.payment_count', 1)->assertJsonPath('data.collections.mixed.amount', '80.0100')->assertJsonPath('data.physical.recorded_expected', '0.0000');
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refunds', ['idempotency_key' => (string) Str::uuid(), 'sale_revision' => $paid['revision'], 'expected_refundable' => '100.01', 'cash_session_id' => $later['id'], 'cash_revision' => 2, 'reason' => 'Devolucion del abono', 'refunds' => [['payment_id' => $paid['payments'][1]['id'], 'amount' => '10', 'reference' => 'REF-ABONO']]])->assertOk();
        $this->getJson($laterPath)->assertOk()->assertJsonPath('data.collections.refunded', '10.0000')->assertJsonPath('data.collections.net', '70.0100')->assertJsonPath('data.collections.mixed.amount', '80.0100');
        $this->assertSame($before, $this->getJson($path)->assertOk()->json('data.collections'));
    }

    public function test_cash_settlement_requires_cash_and_sales_permissions_without_recording_money(): void
    {
        $owner = $this->owner();
        $work = $this->work($owner);
        foreach ([['cash.view'], ['sales.view'], ['cash.view', 'sales.view']] as $permissions) {
            $staff = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner, $permissions) {
                $role = Role::create(['name' => 'Resumen '.Str::uuid(), 'is_system' => false]);
                $role->permissions()->attach(DB::table('permissions')->whereIn('key', $permissions)->pluck('id'), ['tenant_id' => $owner->tenant_id]);

                return User::factory()->create(['role_id' => $role->id, 'all_branches' => true, 'is_active' => true, 'password' => $owner->password]);
            });
            Auth::forgetGuards();
            $this->actingAs($staff, 'web');
            $response = $this->getJson('/api/v1/cash/sessions/'.$work['session']['id'].'/settlement');
            if (count($permissions) === 2) {
                $response->assertOk()->assertJsonPath('data.physical.matches_ledger', true)->assertJsonCount(0, 'data.methods')->assertJsonPath('data.custody_current', null);
            } else {
                $response->assertForbidden();
            }
        }
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseHas('cash_sessions', ['id' => $work['session']['id'], 'revision' => 1]);
    }
}
