<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoyaltyRedemptionPolicyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-02T12:00:30-05:00'));
        $this->owner = $this->company('redemption-policy@example.test');
        $this->branch = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
    }

    private function company(string $email): User
    {
        return app(RegisterCompany::class)->execute(['company_name' => 'Comisiones', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => $email, 'password' => 'SeguraNexora123']);
    }

    private function body(array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'revision' => 0, 'currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'is_enabled' => true, 'step_amount' => '10000', 'points_per_step' => 2, 'basis' => 'product_net_ex_tax', 'rounding' => 'floor_steps', 'reason' => 'Regla autorizada por administrador', ...$extra];
    }

    public function test_redemption_is_opt_in_prospective_versioned_and_old_clients_preserve_terms(): void
    {
        $url = '/api/v1/loyalty-policies?branch_id='.$this->branch;
        $this->postJson('/api/v1/loyalty-policies', $this->body())->assertCreated()->assertJsonPath('data.redemption_enabled', false)->assertJsonPath('data.schema_version', 2);
        $body = $this->body(['revision' => 1, 'redemption_enabled' => true, 'redemption_points' => '50', 'redemption_amount' => '500', 'redemption_mode' => 'fixed_discount']);
        $first = $this->postJson('/api/v1/loyalty-policies', $body)->assertCreated()->assertJsonPath('data.redemption_points', '50')->assertJsonPath('data.redemption_amount', '500.0000')->json('data');
        $this->postJson('/api/v1/loyalty-policies', $body)->assertCreated()->assertJsonPath('data.id', $first['id']);
        $this->travelTo(CarbonImmutable::parse('2026-12-02T12:01:00-05:00'));
        $this->getJson($url)->assertOk()->assertJsonPath('active.redemption_enabled', true);
        $this->postJson('/api/v1/loyalty-policies', $this->body(['revision' => 2, 'step_amount' => '20000']))->assertCreated()->assertJsonPath('data.redemption_enabled', true)->assertJsonPath('data.redemption_points', '50')->assertJsonPath('data.redemption_amount', '500.0000');
        $this->postJson('/api/v1/loyalty-policies', $this->body(['revision' => 3, 'redemption_enabled' => false, 'redemption_points' => null, 'redemption_amount' => null]))->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('active.revision', 2)->assertJsonPath('active.redemption_enabled', true)->assertJsonPath('latest.redemption_enabled', false);
        $this->travelTo(CarbonImmutable::parse('2026-12-02T12:02:00-05:00'));
        $this->getJson($url)->assertOk()->assertJsonPath('active.redemption_enabled', false);
        $this->assertDatabaseHas('loyalty_policies', ['id' => $first['id'], 'redemption_enabled' => true, 'redemption_points' => '50']);
        foreach (['orders', 'sales', 'payments', 'loyalty_entries'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_invalid_redemption_values_and_stale_versions_cannot_change_rules(): void
    {
        $body = $this->body(['redemption_enabled' => true, 'redemption_points' => '50', 'redemption_amount' => '500']);
        foreach ([['redemption_points' => null], ['redemption_points' => '0'], ['redemption_points' => '1.5'], ['redemption_points' => 50], ['redemption_points' => str_repeat('9', 31)], ['redemption_amount' => null], ['redemption_amount' => '0'], ['redemption_amount' => '-1'], ['redemption_amount' => '1.001'], ['redemption_amount' => '1000000000000'], ['redemption_mode' => 'cash']] as $extra) {
            $this->postJson('/api/v1/loyalty-policies', [...$body, ...$extra])->assertUnprocessable();
        }
        $this->assertDatabaseCount('loyalty_policies', 0);
        $this->postJson('/api/v1/loyalty-policies', $body)->assertCreated();
        $this->postJson('/api/v1/loyalty-policies', [...$body, 'idempotency_key' => (string) Str::uuid()])->assertConflict();
    }

    public function test_failed_audit_rolls_back_terms_and_exact_retry_does_not_duplicate_version(): void
    {
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'customer.loyalty.policy_saved') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->body(['redemption_enabled' => true, 'redemption_points' => '50', 'redemption_amount' => '500']);
        $this->postJson('/api/v1/loyalty-policies', $body)->assertServerError();
        $this->assertDatabaseCount('loyalty_policies', 0);
        $fail = false;
        $this->postJson('/api/v1/loyalty-policies', $body)->assertCreated();
        $this->postJson('/api/v1/loyalty-policies', $body)->assertCreated();
        $this->assertDatabaseCount('loyalty_policies', 1);
    }
}
