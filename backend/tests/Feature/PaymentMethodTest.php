<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Category;
use App\Models\PaymentInstrument;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentMethodTest extends TestCase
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

    public function test_methods_are_configurable_paginated_idempotent_and_revision_protected(): void
    {
        $this->owner();
        $default = $this->getJson('/api/v1/payment-methods')->assertOk()->assertJsonPath('data.0.code', 'cash')->json('data.0');
        $key = (string) Str::uuid();
        $method = $this->method(['idempotency_key' => $key, 'code' => ' TRANSFER ']);
        $this->method(['idempotency_key' => $key, 'code' => 'transfer']);
        $this->assertDatabaseCount('payment_methods', 2);
        $this->getJson('/api/v1/payment-methods?per_page=1&page=2')->assertOk()->assertJsonPath('meta.total', 2);
        $this->putJson('/api/v1/payment-methods/'.$method['id'], ['name' => 'Transferencias registradas', 'is_active' => false, 'revision' => 1])->assertOk()->assertJsonPath('data.revision', 2);
        $this->putJson('/api/v1/payment-methods/'.$method['id'], ['name' => 'Nombre obsoleto', 'is_active' => true, 'revision' => 1])->assertConflict();
        $this->putJson('/api/v1/payment-methods/'.$method['id'], ['name' => 'Otra', 'is_active' => true, 'revision' => 2, 'kind' => 'cash'])->assertUnprocessable();
        $this->putJson('/api/v1/payment-methods/'.$default['id'], ['name' => 'Efectivo', 'is_active' => false, 'revision' => 1])->assertUnprocessable();
        $this->getJson('/api/v1/payment-methods?status=inactive')->assertJsonCount(1, 'data');
    }

    public function test_method_edits_replay_once_and_audited_history_is_scoped_and_permission_guarded(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $method = $this->method();
        $body = ['idempotency_key' => (string) Str::uuid(), 'name' => 'Bancolombia demo', 'is_active' => true, 'revision' => 1];
        $path = '/api/v1/payment-methods/'.$method['id'];
        $this->putJson($path, $body)->assertOk()->assertJsonPath('data.revision', 2)->assertJsonPath('data.kind', 'non_cash');
        $this->putJson($path, $body)->assertOk()->assertJsonPath('data.revision', 2);
        $this->putJson($path, [...$body, 'name' => 'Otro contenido'])->assertConflict();
        $this->getJson($path.'/history')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.actor_id', $owner->id)->assertJsonPath('data.0.configuration.name', 'Bancolombia demo')->assertJsonPath('data.0.configuration.revision', 2)->assertJsonPath('data.0.previous_configuration.name', 'Transferencia manual')->assertJsonMissingPath('data.0.ip_address');
        $other = $this->owner('method-history-other@example.test');
        $this->actingAs($other)->getJson($path.'/history')->assertNotFound();
        $this->actingAs($owner);
        app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $role = Role::create(['name' => 'Sin configuracion', 'is_owner' => false]);
            $owner->role_id = $role->id;
            $owner->save();
        });
        $this->actingAs($owner->fresh())->getJson($path.'/history')->assertForbidden();
        $this->putJson($path, $body)->assertForbidden();
    }

    public function test_cash_can_be_disabled_with_another_active_method_but_last_method_cannot_be_disabled(): void
    {
        $this->actingAs($this->owner());
        $cash = $this->getJson('/api/v1/payment-methods')->assertOk()->json('data.0');
        $method = $this->method();
        $this->putJson('/api/v1/payment-methods/'.$cash['id'], ['idempotency_key' => (string) Str::uuid(), 'name' => $cash['name'], 'is_active' => false, 'revision' => 1])->assertOk();
        $this->getJson('/api/v1/payment-methods?status=active')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $method['id']);
        $body = ['idempotency_key' => (string) Str::uuid(), 'name' => $method['name'], 'is_active' => false, 'revision' => 1];
        $this->putJson('/api/v1/payment-methods/'.$method['id'], $body)->assertUnprocessable();
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $this->getJson('/api/v1/payment-methods?status=active')->assertJsonCount(1, 'data');
    }

    public function test_method_configuration_audit_failure_rolls_back_revision_and_idempotency(): void
    {
        $this->actingAs($this->owner());
        $method = $this->method();
        $body = ['idempotency_key' => (string) Str::uuid(), 'name' => 'Nombre nuevo', 'is_active' => true, 'revision' => 1];
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'payment-method.updated') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->putJson('/api/v1/payment-methods/'.$method['id'], $body)->assertServerError();
        $this->assertDatabaseHas('payment_methods', ['id' => $method['id'], 'revision' => 1, 'name' => $method['name']]);
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $fail = false;
        $this->putJson('/api/v1/payment-methods/'.$method['id'], $body)->assertOk()->assertJsonPath('data.revision', 2);
        $this->getJson('/api/v1/payment-methods/'.$method['id'].'/history')->assertJsonPath('meta.total', 2);
    }

    private function policy(array $extra = []): array
    {
        return ['schema_version' => 1, 'icon' => 'landmark', 'color' => 'emerald', 'sort_order' => 3, 'branch_ids' => null, 'channels' => ['takeaway'], 'allow_partial' => true, 'allow_mixed' => true, 'require_reference' => true, 'usage_permission' => null, ...$extra];
    }

    public function test_method_policy_filters_branch_channel_and_enforces_optional_reference_with_frozen_snapshot(): void
    {
        $owner = $this->owner();
        $work = $this->work($owner);
        $branch = $this->getJson('/api/v1/cash/registers')->json('data.0.branch_id');
        $method = $this->method(['configuration' => $this->policy(['branch_ids' => [$branch], 'require_reference' => false])]);
        $this->getJson('/api/v1/payment-methods?status=active&branch_id='.$branch.'&channel=dine_in')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/payment-methods?status=active&branch_id='.$branch.'&channel=takeaway')->assertOk()->assertJsonCount(2, 'data');
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $method, ['payment_reference' => null]))->assertCreated()->assertJsonPath('data.payment.method_configuration.require_reference', false)->json('data');
        $this->putJson('/api/v1/payment-methods/'.$method['id'], ['name' => $method['name'], 'is_active' => true, 'revision' => 1, 'configuration' => $this->policy(['require_reference' => true])])->assertOk();
        $this->getJson('/api/v1/sales/'.$sale['id'])->assertOk()->assertJsonPath('data.payment.method_configuration.require_reference', false);
        $this->getJson('/api/v1/cash/sessions/'.$work['session']['id'])->assertJsonPath('data.expected_amount', '0.0000');
    }

    public function test_method_policy_rejects_partial_payments_disallowed_channels_and_forged_configuration(): void
    {
        $work = $this->work($this->owner());
        $method = $this->method(['configuration' => $this->policy(['allow_partial' => false])]);
        $path = '/api/v1/orders/'.$work['order']['id'].'/collect';
        $this->postJson($path, $this->payload($work, $method, ['payment_amount' => '10', 'received_amount' => '10']))->assertUnprocessable();
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->putJson('/api/v1/payment-methods/'.$method['id'], ['name' => $method['name'], 'is_active' => true, 'revision' => 1, 'configuration' => $this->policy(['channels' => ['dine_in']])])->assertOk();
        $this->postJson($path, $this->payload($work, $method, ['method_revision' => 2]))->assertConflict();
        foreach ([['icon' => 'script'], ['channels' => []], ['branch_ids' => []], ['schema_version' => 2], ['usage_permission' => 'platform.owner']] as $extra) {
            $this->putJson('/api/v1/payment-methods/'.$method['id'], ['name' => $method['name'], 'is_active' => true, 'revision' => 2, 'configuration' => $this->policy($extra)])->assertUnprocessable();
        }
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_method_policy_preserves_non_mixing_rule_from_original_payment_and_validates_foreign_branches(): void
    {
        $owner = $this->owner();
        $work = $this->work($owner);
        $method = $this->method(['configuration' => $this->policy(['allow_mixed' => false])]);
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $method, ['payment_amount' => '40', 'received_amount' => '40']))->assertCreated()->json('data');
        $cash = $this->getJson('/api/v1/payment-methods')->json('data.0');
        $payment = ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'sale_revision' => $sale['revision'], 'expected_balance' => '60.01', 'payments' => [['payment_method_id' => $cash['id'], 'method_revision' => 1, 'amount' => '60.01', 'received_amount' => '60.01']]];
        $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', $payment)->assertUnprocessable();
        $payment['payments'][0] = ['payment_method_id' => $method['id'], 'method_revision' => 1, 'amount' => '60.01', 'received_amount' => '60.01', 'reference' => 'Segundo pago mismo metodo'];
        $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', $payment)->assertOk()->assertJsonPath('data.status', 'paid');
        $other = $this->owner('policy-other@example.test');
        $foreign = app(TenantContext::class)->run($other->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->actingAs($owner);
        $this->putJson('/api/v1/payment-methods/'.$method['id'], ['name' => $method['name'], 'is_active' => true, 'revision' => 1, 'configuration' => $this->policy(['branch_ids' => [$foreign]])])->assertNotFound();
    }

    private function instrument(array $extra = []): array
    {
        return $this->postJson('/api/v1/payment-instruments', ['idempotency_key' => (string) Str::uuid(), 'kind' => 'receiver', 'code' => 'demo-bank', 'name' => 'Bancolombia demo', 'currency' => 'COP', 'is_active' => true, 'branch_ids' => null, 'details' => ['institution' => 'Bancolombia DEMO', 'holder' => 'DATOS DE PRUEBA', 'identifier' => 'DEMO-ACCOUNT-1234', 'account_type' => 'savings'], ...$extra])->assertCreated()->json('data');
    }

    public function test_receiver_selection_is_required_encrypted_masked_and_frozen_on_payment(): void
    {
        $work = $this->work($this->owner());
        $receiver = $this->instrument();
        $stored = DB::table('payment_instruments')->where('id', $receiver['id'])->value('details');
        $this->assertStringNotContainsString('DEMO-ACCOUNT-1234', $stored);
        $branch = $this->getJson('/api/v1/cash/registers')->json('data.0.branch_id');
        $this->getJson('/api/v1/payment-instruments?for_payment=1&branch_id='.$branch.'&currency=COP&kind=receiver')->assertOk()->assertJsonPath('data.0.identifier_hint', '***1234')->assertJsonMissingPath('data.0.details');
        $method = $this->method(['configuration' => $this->policy(['instrument_requirement' => 'required', 'instrument_kind' => 'receiver'])]);
        $path = '/api/v1/orders/'.$work['order']['id'].'/collect';
        $body = $this->payload($work, $method);
        $this->postJson($path, $body)->assertUnprocessable();
        $this->assertDatabaseCount('payments', 0);
        $this->postJson($path, [...$body, 'instrument_id' => $receiver['id'], 'instrument_revision' => 99])->assertConflict();
        $sale = $this->postJson($path, [...$body, 'instrument_id' => $receiver['id'], 'instrument_revision' => 1])->assertCreated()->assertJsonPath('data.payment.instrument_snapshot.name', 'Bancolombia demo')->assertJsonPath('data.payment.instrument_snapshot.identifier_hint', '***1234')->json('data');
        $this->putJson('/api/v1/payment-instruments/'.$receiver['id'], ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'name' => 'Banco editado', 'currency' => 'COP', 'is_active' => false, 'branch_ids' => null, 'details' => [...$receiver['details'], 'identifier' => 'DEMO-ACCOUNT-9999']])->assertOk();
        $this->getJson('/api/v1/sales/'.$sale['id'])->assertOk()->assertJsonPath('data.payment.instrument_snapshot.identifier_hint', '***1234');
        $this->getJson('/api/v1/cash/sessions/'.$work['session']['id'])->assertJsonPath('data.expected_amount', '0.0000');
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_card_terminal_requires_branch_and_valid_settlement_receiver_and_supports_payment(): void
    {
        $work = $this->work($this->owner());
        $branch = $this->getJson('/api/v1/cash/registers')->json('data.0.branch_id');
        $receiver = $this->instrument();
        $terminal = $this->instrument(['kind' => 'card_terminal', 'code' => 'demo-card', 'name' => 'Datafono DEMO', 'branch_ids' => [$branch], 'details' => ['provider' => 'Proveedor DEMO', 'device_identifier' => 'DEMO-DEVICE-01'], 'settlement_receiver_id' => $receiver['id']]);
        $method = $this->method(['configuration' => $this->policy(['instrument_requirement' => 'required', 'instrument_kind' => 'card_terminal'])]);
        $body = $this->payload($work, $method, ['instrument_id' => $terminal['id'], 'instrument_revision' => 1]);
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $body)->assertCreated()->assertJsonPath('data.payment.instrument_snapshot.device_identifier', 'DEMO-DEVICE-01')->assertJsonPath('data.payment.instrument_snapshot.settlement_receiver.identifier_hint', '***1234');
        $this->postJson('/api/v1/payment-instruments', ['idempotency_key' => (string) Str::uuid(), 'kind' => 'card_terminal', 'code' => 'bad-card', 'name' => 'Sin sucursal', 'currency' => 'COP', 'is_active' => true, 'branch_ids' => null, 'details' => ['provider' => 'DEMO', 'device_identifier' => 'NOT-A-CARD']])->assertUnprocessable();
        $this->postJson('/api/v1/payment-instruments', ['idempotency_key' => (string) Str::uuid(), 'kind' => 'receiver', 'code' => 'unsafe', 'name' => 'Datos prohibidos', 'currency' => 'COP', 'is_active' => true, 'branch_ids' => null, 'details' => ['pan' => '4111111111111111', 'cvv' => '123']])->assertUnprocessable();
    }

    public function test_instruments_reject_foreign_tenant_currency_and_unprivileged_access(): void
    {
        $owner = $this->owner();
        $work = $this->work($owner);
        $receiver = $this->instrument(['currency' => 'USD']);
        $method = $this->method(['configuration' => $this->policy(['instrument_requirement' => 'required', 'instrument_kind' => 'receiver'])]);
        $body = $this->payload($work, $method, ['instrument_id' => $receiver['id'], 'instrument_revision' => 1]);
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $body)->assertConflict();
        $other = $this->owner('instrument-other@example.test');
        $this->actingAs($other);
        $foreign = $this->instrument();
        $this->actingAs($owner);
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', [...$body, 'instrument_id' => $foreign['id']])->assertNotFound();
        $this->getJson('/api/v1/payment-instruments')->assertOk()->assertJsonCount(1, 'data');
        app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $role = Role::create(['name' => 'Sin instrumentos', 'is_owner' => false]);
            $owner->role_id = $role->id;
            $owner->save();
        });
        $this->actingAs($owner->fresh())->getJson('/api/v1/payment-instruments')->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_instrument_edits_replay_once_and_audit_failure_rolls_back(): void
    {
        $this->actingAs($this->owner());
        $receiver = $this->instrument();
        $body = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'name' => 'Cuenta demo actualizada', 'currency' => 'COP', 'is_active' => true, 'branch_ids' => null, 'details' => $receiver['details']];
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'payment.instrument.saved') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $path = '/api/v1/payment-instruments/'.$receiver['id'];
        $this->putJson($path, $body)->assertServerError();
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $this->assertDatabaseHas('payment_instruments', ['id' => $receiver['id'], 'revision' => 1]);
        $fail = false;
        $this->putJson($path, $body)->assertOk()->assertJsonPath('data.revision', 2);
        $this->putJson($path, $body)->assertOk()->assertJsonPath('data.revision', 2);
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'payment.instrument.saved')->count());
    }

    public function test_instrument_replay_rechecks_branch_scope_before_returning_private_details(): void
    {
        $owner = $this->owner();
        [$branch,$other] = app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $branch = Branch::firstOrFail()->id;
            $other = Branch::create(['name' => 'Otra', 'code' => 'OTHER', 'is_active' => true])->id;
            $owner->all_branches = false;
            $owner->save();
            $owner->branches()->syncWithPivotValues([$branch], ['tenant_id' => $owner->tenant_id]);

            return [$branch, $other];
        });
        $this->actingAs($owner->fresh());
        $body = ['idempotency_key' => (string) Str::uuid(), 'kind' => 'receiver', 'code' => 'scoped-bank', 'name' => 'Cuenta propia', 'currency' => 'COP', 'is_active' => true, 'branch_ids' => [$branch], 'details' => ['institution' => 'DEMO', 'holder' => 'DEMO', 'identifier' => 'DEMO-0001', 'account_type' => 'wallet']];
        $id = $this->postJson('/api/v1/payment-instruments', $body)->assertCreated()->json('data.id');
        app(TenantContext::class)->run($owner->tenant_id, fn () => PaymentInstrument::findOrFail($id)->update(['branch_ids' => [$other]]));
        $this->postJson('/api/v1/payment-instruments', $body)->assertForbidden()->assertJsonMissingPath('data.details');
        $this->getJson('/api/v1/payment-instruments')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_manual_non_cash_payment_preserves_snapshot_and_never_changes_cash(): void
    {
        $work = $this->work($this->owner());
        $method = $this->method();
        $payload = $this->payload($work, $method);
        $path = '/api/v1/orders/'.$work['order']['id'].'/collect';
        $sale = $this->postJson($path, $payload)->assertCreated()->assertJsonPath('data.payment.provenance', 'operator')->assertJsonPath('data.payment.method_kind', 'non_cash')->assertJsonPath('data.payment.change_amount', '0.0000')->json('data');
        $this->postJson($path, $payload)->assertCreated()->assertJsonPath('data.id', $sale['id']);
        $this->putJson('/api/v1/payment-methods/'.$method['id'], ['name' => 'Nuevo nombre', 'is_active' => false, 'revision' => 1])->assertOk();
        $this->getJson('/api/v1/sales/'.$sale['id'])->assertJsonPath('data.payment.method_name', 'Transferencia manual')->assertJsonPath('data.payment.reference', 'Registro manual REF-001');
        $this->getJson('/api/v1/cash/sessions/'.$work['session']['id'])->assertJsonPath('data.expected_amount', '0.0000')->assertJsonPath('data.revision', 2);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertNull(DB::table('payments')->value('cash_movement_id'));
    }

    public function test_reference_exact_amount_and_manual_provenance_are_enforced(): void
    {
        $work = $this->work($this->owner());
        $method = $this->method();
        $path = '/api/v1/orders/'.$work['order']['id'].'/collect';
        foreach ([['payment_reference' => null], ['received_amount' => '200'], ['provenance' => 'gateway'], ['provider_confirmed' => true]] as $extra) {
            $this->postJson($path, $this->payload($work, $method, $extra))->assertUnprocessable();
        }
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_inactive_or_stale_methods_cannot_create_payments(): void
    {
        $work = $this->work($this->owner());
        $method = $this->method();
        $path = '/api/v1/orders/'.$work['order']['id'].'/collect';
        $this->postJson($path, $this->payload($work, $method, ['method_revision' => 2]))->assertConflict();
        $this->putJson('/api/v1/payment-methods/'.$method['id'], ['name' => $method['name'], 'is_active' => false, 'revision' => 1])->assertOk();
        $this->postJson($path, $this->payload($work, $method, ['method_revision' => 2]))->assertConflict();
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_non_cash_refund_uses_original_method_even_if_archived_and_is_idempotent(): void
    {
        $work = $this->work($this->owner());
        $method = $this->method();
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $method))->assertCreated()->json('data');
        $this->putJson('/api/v1/payment-methods/'.$method['id'], ['name' => 'Archivado', 'is_active' => false, 'revision' => 1])->assertOk();
        $path = '/api/v1/sales/'.$sale['id'].'/refund';
        $payload = ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'reason' => 'Devolución registrada'];
        $this->postJson($path, $payload)->assertUnprocessable();
        $payload['refund_reference'] = 'REF-DEV-001';
        $this->postJson($path, $payload)->assertOk()->assertJsonPath('data.status', 'refunded')->assertJsonPath('data.refund.reference', 'REF-DEV-001');
        $this->postJson($path, $payload)->assertOk();
        $this->postJson($path, [...$payload, 'idempotency_key' => (string) Str::uuid()])->assertConflict();
        $this->getJson('/api/v1/cash/sessions/'.$work['session']['id'])->assertJsonPath('data.expected_amount', '0.0000')->assertJsonPath('data.revision', 3);
        $this->assertDatabaseCount('sale_refunds', 1);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_method_tenant_is_enforced_in_routes_services_and_foreign_key(): void
    {
        $first = $this->owner();
        $method = $this->method();
        $second = $this->owner('other@example.test');
        $work = $this->work($second);
        $this->getJson('/api/v1/payment-methods')->assertJsonCount(1, 'data');
        $this->putJson('/api/v1/payment-methods/'.$method['id'], ['name' => 'Ajeno', 'is_active' => true, 'revision' => 1])->assertNotFound();
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $method))->assertNotFound();
        $own = $this->method();
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $own))->assertCreated()->json('data');
        $this->expectException(QueryException::class);
        DB::table('payments')->where('sale_id', $sale['id'])->update(['payment_method_id' => $method['id']]);
    }

    public function test_unprivileged_role_cannot_configure_or_view_methods(): void
    {
        $owner = $this->owner();
        $role = DB::table('roles')->where('tenant_id', $owner->tenant_id)->where('name', 'Encargado de inventario')->first();
        $user = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role_id' => $role->id]);
        $this->actingAs($user);
        $this->getJson('/api/v1/payment-methods')->assertForbidden();
        $this->postJson('/api/v1/payment-methods', ['name' => 'Sin permiso'])->assertForbidden();
    }

    public function test_configured_cash_method_keeps_legacy_cash_ledger_behavior(): void
    {
        $work = $this->work($this->owner());
        $method = $this->method(['name' => 'Efectivo operativo', 'code' => 'cash_ops', 'kind' => 'cash']);
        $sale = $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $method, ['received_amount' => '200']))->assertCreated()->assertJsonPath('data.payment.change_amount', '99.9900')->json('data');
        $this->getJson('/api/v1/cash/sessions/'.$work['session']['id'])->assertJsonPath('data.expected_amount', '100.0100');
        $this->postJson('/api/v1/sales/'.$sale['id'].'/refund', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['session']['id'], 'cash_revision' => 2, 'reason' => 'Devolución en efectivo'])->assertOk();
        $this->getJson('/api/v1/cash/sessions/'.$work['session']['id'])->assertJsonPath('data.expected_amount', '0.0000');
        $this->assertDatabaseCount('cash_movements', 2);
    }
}
