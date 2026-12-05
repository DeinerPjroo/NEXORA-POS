<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class LoyaltyRedemptionPolicyConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_concurrent_loyalty_policy_changes_and_exact_retries_preserve_versions(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Comisiones SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'redemption-policy-sql@example.test', 'password' => 'SeguraNexora123']);
        $branch = app(TenantContext::class)->run($actor->tenant_id, fn () => Branch::firstOrFail()->id);
        $data = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'revision' => 0, 'currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'is_enabled' => true, 'step_amount' => '10000', 'points_per_step' => 2, 'basis' => 'product_net_ex_tax', 'rounding' => 'floor_steps', 'redemption_enabled' => true, 'redemption_points' => '9007199254740993', 'redemption_amount' => '500', 'reason' => 'Regla acordada'];
        $jobs = [
            ['operation' => 'loyalty.policy', 'actor_id' => $actor->id, 'resource_id' => null, 'data' => $data],
            ['operation' => 'loyalty.policy', 'actor_id' => $actor->id, 'resource_id' => null, 'data' => [...$data, 'idempotency_key' => (string) Str::uuid(), 'step_amount' => '20000']],
        ];
        $accepted = array_column($this->race($jobs), 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = $jobs[array_search(true, $accepted, true)];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $next = [...$winner, 'data' => [...$data, 'idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'step_amount' => '30000']];
        $other = [...$next, 'data' => [...$next['data'], 'idempotency_key' => (string) Str::uuid(), 'step_amount' => '40000']];
        $accepted = array_column($this->race([$next, $other]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('loyalty_policies', 2);
        $this->assertDatabaseHas('loyalty_policies', ['branch_id' => $branch, 'revision' => 1, 'step_amount' => $winner['data']['step_amount']]);
        $this->assertSame('9007199254740993', (string) DB::table('loyalty_policies')->where('revision', 1)->value('redemption_points'));
        $this->assertDatabaseHas('loyalty_policies', ['revision' => 2, 'redemption_enabled' => true, 'redemption_amount' => '500.0000']);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseCount('sales', 0);
    }
}
