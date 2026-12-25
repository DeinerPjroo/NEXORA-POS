<?php

namespace Tests\Feature;

use App\Models\CloudUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;
use Tests\Support\CloudOfflineFixture;

final class CloudOfflineBudgetConcurrencyTest extends SqlConcurrencyTestCase
{
    use CloudOfflineFixture;

    public function test_parallel_assignments_do_not_overallocate(): void
    {
        $this->requireSql();
        [$owner, $actor, $r, $admin, , $branch] = $this->cloudFixture();
        $admin->execute($r, 'policy.configure', $owner->tenant_id, $this->command(['revision' => 0, 'window_seconds' => 86400, 'device_limit' => 4]));
        $branchUuid = (string) Str::uuid();
        [$first] = $this->registerInstallation($admin, $r, $owner->tenant_id, $branch, $branchUuid);
        [$second] = $this->registerInstallation($admin, $r, $owner->tenant_id, $branch, $branchUuid);
        $other = CloudUser::create(['name' => 'Segundo Cloud ficticio', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-Cloud-923!', 'role' => 'owner', 'is_active' => true, 'auth_version' => 1, 'mfa_enabled_at' => now()]);
        $inputs = [];
        foreach ([[$first, $actor], [$second, $other]] as [$installation, $user]) {
            $inputs[] = ['operation' => 'cloud.offline.allocate', 'actor_id' => $user->id, 'tenant_id' => $owner->tenant_id, 'data' => $this->command(['installation_uuid' => $installation['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $this->budgets(2)])];
        }
        $results = $this->race($inputs);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame([200, 409], $statuses);
        $this->assertSame(2, $admin->inspect($r, $owner->tenant_id)['held_budgets']['employee']);
        $this->assertSame(1, DB::table('cloud_offline_installations')->where('state', 'allocated')->count());
        $this->assertSame(0, DB::table('cloud_offline_issuances')->count());
        $this->assertSame(0, DB::table('sales')->count());
        $this->assertSame(0, DB::table('payments')->count());
    }
}
