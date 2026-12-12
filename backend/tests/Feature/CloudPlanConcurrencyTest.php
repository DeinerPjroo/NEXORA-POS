<?php

namespace Tests\Feature;

use App\Models\CloudPlan;
use App\Models\CloudPlanVersion;
use App\Models\CloudUser;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

final class CloudPlanConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_competing_plan_revisions_and_identical_retries_append_conditions_once(): void
    {
        $this->requireSql();
        $a = CloudUser::create(['name' => 'A', 'email' => 'plan-a@example.test', 'password' => 'PlanSegura123!', 'role' => 'owner', 'is_active' => true]);
        $b = CloudUser::create(['name' => 'B', 'email' => 'plan-b@example.test', 'password' => 'PlanSegura123!', 'role' => 'owner', 'is_active' => true]);
        $root = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $a->id]);
        $data = ['name' => 'Base', 'description' => null, 'currency' => 'COP', 'monthly_price' => null, 'annual_price' => null, 'trial_days' => 0, 'branch_limit' => 1, 'employee_limit' => null, 'terminal_limit' => null, 'modules' => ['pos', 'cash'], 'features' => [], 'support_level' => null, 'display_order' => 0];
        CloudPlanVersion::create(['cloud_plan_id' => $root->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => [...$data, 'state' => 'draft', 'visible' => false], 'created_by' => $a->id, 'reason' => 'Fixture', 'created_at' => now()]);
        $first = ['operation' => 'cloud.plan.save', 'actor_id' => $a->id, 'resource_id' => $root->id, 'data' => [...$data, 'operation_id' => (string) Str::uuid(), 'revision' => 1, 'confirmed' => true, 'reason' => 'Edit A', 'name' => 'A']];
        $second = [...$first, 'actor_id' => $b->id, 'data' => [...$first['data'], 'operation_id' => (string) Str::uuid(), 'name' => 'B']];
        $accepted = array_column($this->race([$first, $second]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('cloud_plan_versions', 2);
        $repeat = [...$first, 'data' => [...$first['data'], 'revision' => 2, 'operation_id' => (string) Str::uuid(), 'name' => 'Final']];
        $this->assertSame([true, true], array_column($this->race([$repeat, $repeat]), 'accepted'));
        $this->assertDatabaseCount('cloud_plan_versions', 3);
        $this->assertDatabaseCount('cloud_audit_logs', 2);
        $this->assertSame(3, $root->fresh()->revision);
        $this->assertSame('Base', CloudPlanVersion::where('revision', 1)->firstOrFail()->conditions['name']);
    }

    public function test_plan_state_and_condition_edits_share_one_revision_lock(): void
    {
        $this->requireSql();
        $a = CloudUser::create(['name' => 'State', 'email' => 'plan-state@example.test', 'password' => 'PlanSegura123!', 'role' => 'owner', 'is_active' => true]);
        $b = CloudUser::create(['name' => 'Editor', 'email' => 'plan-editor@example.test', 'password' => 'PlanSegura123!', 'role' => 'owner', 'is_active' => true]);
        $root = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $a->id]);
        $data = ['name' => 'Race', 'description' => null, 'currency' => 'COP', 'monthly_price' => '10.00', 'annual_price' => null, 'trial_days' => 0, 'branch_limit' => 1, 'employee_limit' => 1, 'terminal_limit' => 1, 'modules' => ['pos', 'cash'], 'features' => [], 'support_level' => null, 'display_order' => 0];
        CloudPlanVersion::create(['cloud_plan_id' => $root->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => [...$data, 'state' => 'draft', 'visible' => false], 'created_by' => $a->id, 'reason' => 'Fixture', 'created_at' => now()]);
        $state = ['operation' => 'cloud.plan.state', 'actor_id' => $a->id, 'resource_id' => $root->id, 'data' => ['operation_id' => (string) Str::uuid(), 'revision' => 1, 'state' => 'active', 'visible' => false, 'reason' => 'Activar', 'confirmed' => true]];
        $edit = ['operation' => 'cloud.plan.save', 'actor_id' => $b->id, 'resource_id' => $root->id, 'data' => [...$data, 'operation_id' => (string) Str::uuid(), 'revision' => 1, 'reason' => 'Editar', 'confirmed' => true, 'monthly_price' => '20.00']];
        $accepted = array_column($this->race([$state, $edit]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertSame(2, $root->fresh()->revision);
        $this->assertDatabaseCount('cloud_plan_versions', 2);
        $this->assertDatabaseCount('cloud_audit_logs', 1);
        $this->assertSame('10.00', CloudPlanVersion::where('revision', 1)->firstOrFail()->conditions['monthly_price']);
    }
}
