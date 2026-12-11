<?php

namespace Tests\Feature;

use App\Domains\Cloud\CompanyAccess;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Http\Controllers\Cloud\CloudBranchController;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\CloudUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

final class CloudAccessConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_suspension_racing_cash_open_never_suspends_an_open_register(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Race', 'business_type' => 'restaurant', 'branch_name' => 'Main', 'name' => 'Owner', 'email' => 'race-cloud@example.test', 'password' => 'SeguraNexora123!']);
        $cloud = CloudUser::create(['name' => 'Platform', 'email' => 'race-platform@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $register = app(TenantContext::class)->run($owner->tenant_id, fn () => CashRegister::firstOrFail()->id);
        $suspend = ['operation' => 'cloud.access', 'actor_id' => $cloud->id, 'resource_id' => $owner->tenant_id, 'data' => ['operation_id' => (string) Str::uuid(), 'revision' => 0, 'state' => 'suspended', 'reason' => 'Manual', 'confirmed' => true]];
        $open = ['operation' => 'cash.open', 'actor_id' => $owner->id, 'resource_id' => $register, 'data' => ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '0', 'currency' => 'COP']];
        $results = $this->race([$suspend, $open]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $state = CompanyAccess::state($owner->tenant_id)['state'];
        $this->assertSame($state === 'enabled' ? 1 : 0, DB::table('cash_sessions')->whereNull('closed_at')->count());
        if ($state === 'suspended') {
            $this->assertSame([true, true], array_column($this->race([$suspend, $suspend]), 'accepted'));
            $this->assertDatabaseCount('cloud_company_access', 1);
            $this->assertDatabaseCount('cloud_audit_logs', 1);
        }
    }

    public function test_branch_deactivation_racing_cash_open_never_disables_an_open_register(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Branch race', 'business_type' => 'restaurant', 'branch_name' => 'Main', 'name' => 'Owner', 'email' => 'branch-race@example.test', 'password' => 'SeguraNexora123!']);
        $cloud = CloudUser::create(['name' => 'Platform', 'email' => 'branch-race-platform@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $branch = Branch::withoutGlobalScopes()->where('tenant_id', $owner->tenant_id)->firstOrFail();
        $register = app(TenantContext::class)->run($owner->tenant_id, fn () => CashRegister::where('branch_id', $branch->id)->firstOrFail()->id);
        $change = ['operation' => 'cloud.branch.state', 'actor_id' => $cloud->id, 'company_id' => $owner->tenant_id, 'resource_id' => $branch->id, 'data' => ['operation_id' => (string) Str::uuid(), 'expected_revision' => CloudBranchController::dto($branch)['revision'], 'is_active' => false, 'reason' => 'Manual', 'confirmed' => true]];
        $open = ['operation' => 'cash.open', 'actor_id' => $owner->id, 'resource_id' => $register, 'data' => ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '0', 'currency' => 'COP']];
        $accepted = array_column($this->race([$change, $open]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertSame($branch->fresh()->is_active ? 1 : 0, DB::table('cash_sessions')->whereNull('closed_at')->count());
        $this->assertDatabaseCount('cash_registers', 1);
    }
}
