<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class CouponConcurrencyTest extends SqlConcurrencyTestCase
{
    private function work(): array
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Membresias SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'membership-sql@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        $branch = app(TenantContext::class)->run($actor->tenant_id, fn () => Branch::firstOrFail()->id);

        return compact('actor', 'branch');
    }

    public function test_duplicate_code_creation_and_exact_retry_are_serialized(): void
    {
        $w = $this->work();
        $p = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $w['branch'], 'code' => 'SQL5', 'name' => 'SQL coupon', 'is_active' => true, 'reason' => 'Authorized campaign', 'expected_currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'discount_amount' => '5000.00', 'minimum_subtotal' => '30000.00', 'maximum_uses' => 5, 'starts_on' => now('America/Bogota')->toDateString(), 'ends_on' => now('America/Bogota')->addDay()->toDateString(), 'channels' => ['takeaway']];
        $job = ['operation' => 'coupon.save', 'actor_id' => $w['actor']->id, 'resource_id' => null, 'data' => $p];
        $jobs = [$job, [...$job, 'data' => [...$p, 'idempotency_key' => (string) Str::uuid()]]];
        $r = array_column($this->race($jobs), 'accepted');
        $sorted = $r;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = $jobs[array_search(true, $r, true)];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('coupons', 1);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }
}
