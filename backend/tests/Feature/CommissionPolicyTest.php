<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CommissionPolicy;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommissionPolicyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-02T12:00:30-05:00'));
        $this->owner = $this->company('commission@example.test');
        $this->branch = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
    }

    private function company(string $email): User
    {
        return app(RegisterCompany::class)->execute(['company_name' => 'Comisiones', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => $email, 'password' => 'SeguraNexora123']);
    }

    private function body(array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'revision' => 0, 'currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'is_enabled' => true, 'percentage' => '5.25', 'basis' => 'product_net_ex_tax', 'attribution' => 'order_creator', 'reason' => 'Regla autorizada por administrador', ...$extra];
    }

    public function test_commission_policy_versions_are_prospective_replay_safe_and_do_not_create_money(): void
    {
        $url = '/api/v1/commission-policies?branch_id='.$this->branch;
        $this->getJson($url)->assertOk()->assertJsonPath('latest', null)->assertJsonPath('active', null);
        $body = $this->body();
        $first = $this->postJson('/api/v1/commission-policies', $body)->assertCreated()->assertJsonPath('data.percentage', '5.2500')->assertJsonPath('data.effective_at', '2026-12-02T17:01:00.000000Z')->json('data');
        $this->postJson('/api/v1/commission-policies', $body)->assertCreated()->assertJsonPath('data.id', $first['id']);
        $this->postJson('/api/v1/commission-policies', $this->body(['revision' => 1, 'percentage' => '7', 'attribution' => 'initial_waiter']))->assertCreated()->assertJsonPath('data.revision', 2);
        $this->getJson($url)->assertOk()->assertJsonPath('active', null)->assertJsonPath('latest.revision', 2)->assertJsonCount(2, 'data');
        $this->travelTo(CarbonImmutable::parse('2026-12-02T12:01:00-05:00'));
        $this->getJson($url)->assertOk()->assertJsonPath('active.revision', 2)->assertJsonPath('active.percentage', '7.0000');
        $this->postJson('/api/v1/commission-policies', $this->body(['revision' => 2, 'is_enabled' => false, 'percentage' => '0']))->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('active.revision', 2)->assertJsonPath('latest.revision', 3);
        $this->travelTo(CarbonImmutable::parse('2026-12-02T12:02:00-05:00'));
        $this->getJson($url)->assertOk()->assertJsonPath('active.revision', 3)->assertJsonPath('active.is_enabled', false);
        $this->postJson('/api/v1/commission-policies', $body)->assertCreated()->assertJsonPath('data.id', $first['id']);
        $this->assertDatabaseCount('commission_policies', 3);
        foreach (['orders', 'sales', 'payments', 'cash_movements'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        app(TenantContext::class)->run($this->owner->tenant_id, function () use ($first) {
            $this->expectException(\LogicException::class);
            CommissionPolicy::findOrFail($first['id'])->update(['percentage' => '50']);
        });
    }

    public function test_commission_policy_rejects_stale_context_invalid_rates_and_rolls_back_audit_failure(): void
    {
        foreach ([['revision' => 1], ['currency' => 'USD'], ['expected_timezone' => 'UTC']] as $change) {
            $this->postJson('/api/v1/commission-policies', $this->body($change))->assertConflict();
        }
        foreach ([['percentage' => '0'], ['percentage' => '100.01'], ['percentage' => '-1'], ['percentage' => '1.001'], ['percentage' => 5], ['basis' => 'gross'], ['attribution' => 'cashier'], ['effective_at' => '2020-01-01'], ['tenant_id' => $this->owner->tenant_id]] as $change) {
            $this->postJson('/api/v1/commission-policies', $this->body($change))->assertUnprocessable();
        }
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'employee.commission.policy_saved') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->body(['percentage' => '100']);
        $this->postJson('/api/v1/commission-policies', $body)->assertServerError();
        $this->assertDatabaseCount('commission_policies', 0);
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $fail = false;
        $this->postJson('/api/v1/commission-policies', $body)->assertCreated();
        $this->postJson('/api/v1/commission-policies', [...$body, 'percentage' => '99'])->assertConflict();
        app(TenantContext::class)->run($this->owner->tenant_id, fn () => Branch::findOrFail($this->branch)->update(['is_active' => false]));
        $this->postJson('/api/v1/commission-policies', $this->body(['revision' => 1]))->assertConflict();
    }

    public function test_commission_policy_permissions_tenant_and_branch_are_guarded_even_on_replay(): void
    {
        $body = $this->body();
        $this->postJson('/api/v1/commission-policies', $body)->assertCreated();
        $url = '/api/v1/commission-policies?branch_id='.$this->branch;
        $originalRole = $this->owner->role_id;
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Consulta comisiones', 'is_owner' => false]));
        $role->permissions()->attach(Permission::where('key', 'team.view')->value('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertForbidden();
        $role->permissions()->attach(Permission::where('key', 'commissions.view')->value('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertOk();
        $this->postJson('/api/v1/commission-policies', $body)->assertForbidden();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertNotFound();
        $this->postJson('/api/v1/commission-policies', $body)->assertNotFound();
        $other = $this->company('commission-other@example.test');
        $this->actingAs($other);
        $this->getJson($url)->assertNotFound();
        $this->postJson('/api/v1/commission-policies', $body)->assertNotFound();
        $this->assertDatabaseCount('commission_policies', 1);
    }
}
