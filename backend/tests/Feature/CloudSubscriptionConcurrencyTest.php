<?php

namespace Tests\Feature;

use App\Domains\Cloud\CloudLicense;
use App\Domains\Cloud\CloudSubscriptionState;
use App\Domains\Identity\ManagePosTerminal;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\CloudPlan;
use App\Models\CloudPlanVersion;
use App\Models\CloudSubscription;
use App\Models\CloudSubscriptionEvent;
use App\Models\CloudSubscriptionGrace;
use App\Models\CloudSubscriptionTransition;
use App\Models\CloudUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

final class CloudSubscriptionConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_competing_initial_assignments_and_renewals_keep_one_root_and_replay_exactly(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Company', 'business_type' => 'restaurant', 'branch_name' => 'Main', 'name' => 'Owner', 'email' => 'subscription-race@example.test', 'password' => 'SeguraNexora123!']);
        $a = CloudUser::create(['name' => 'A', 'email' => 'sub-a@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $b = CloudUser::create(['name' => 'B', 'email' => 'sub-b@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $plan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $a->id]);
        $version = CloudPlanVersion::create(['cloud_plan_id' => $plan->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => ['name' => 'Plan', 'state' => 'active', 'visible' => false, 'currency' => 'COP', 'monthly_price' => '100.10', 'annual_price' => null, 'trial_days' => 0, 'branch_limit' => 1, 'employee_limit' => 1, 'terminal_limit' => 1, 'modules' => ['pos']], 'reason' => 'Fixture', 'created_by' => $a->id, 'created_at' => now()]);
        $job = ['operation' => 'cloud.subscription.create', 'actor_id' => $a->id, 'resource_id' => $owner->tenant_id, 'data' => ['operation_id' => (string) Str::uuid(), 'plan_id' => $plan->id, 'plan_version_id' => $version->id, 'plan_revision' => 1, 'cycle' => 'monthly', 'expected_price' => '100.10', 'expected_currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'reason' => 'Asignar', 'observations' => null, 'confirmed' => true]];
        $other = [...$job, 'actor_id' => $b->id, 'data' => [...$job['data'], 'operation_id' => (string) Str::uuid()]];
        $results = $this->race([$job, $other]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('cloud_subscriptions', 1);
        $this->assertDatabaseCount('cloud_subscription_events', 1);
        $winner = $results[0]['accepted'] ? $job : $other;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('cloud_subscription_events', 1);
        $this->assertDatabaseCount('cloud_audit_logs', 1);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $renew = ['operation' => 'cloud.subscription.renew', 'actor_id' => $a->id, 'resource_id' => $owner->tenant_id, 'data' => ['operation_id' => (string) Str::uuid(), 'revision' => 1, 'plan_version_id' => $version->id, 'cycle' => 'monthly', 'expected_price' => '100.10', 'expected_currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'reason' => 'Renovar', 'observations' => null, 'confirmed' => true]];
        $otherRenew = [...$renew, 'actor_id' => $b->id, 'data' => [...$renew['data'], 'operation_id' => (string) Str::uuid()]];
        $renewed = $this->race([$renew, $otherRenew]);
        $accepted = array_column($renewed, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $winningRenewal = $renewed[0]['accepted'] ? $renew : $otherRenew;
        $this->assertSame([true, true], array_column($this->race([$winningRenewal, $winningRenewal]), 'accepted'));
        $this->assertDatabaseCount('cloud_subscriptions', 1);
        $this->assertDatabaseCount('cloud_subscription_events', 2);
        $this->assertDatabaseCount('cloud_audit_logs', 2);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $targetPlan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $a->id]);
        $targetVersion = CloudPlanVersion::create(['cloud_plan_id' => $targetPlan->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => [...$version->conditions, 'name' => 'Otro plan', 'monthly_price' => '200.00', 'branch_limit' => 5], 'reason' => 'Fixture cambio', 'created_by' => $a->id, 'created_at' => now()]);
        $change = ['operation' => 'cloud.subscription.change', 'actor_id' => $a->id, 'resource_id' => $owner->tenant_id, 'data' => [...$renew['data'], 'operation_id' => (string) Str::uuid(), 'revision' => 2, 'target_plan_id' => $targetPlan->id, 'target_plan_revision' => 1, 'target_plan_version_id' => $targetVersion->id, 'expected_price' => '200.00']];
        $competingRenewal = [...$otherRenew, 'data' => [...$otherRenew['data'], 'operation_id' => (string) Str::uuid(), 'revision' => 2]];
        $changed = $this->race([$change, $competingRenewal]);
        $accepted = array_column($changed, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $winner = $changed[0]['accepted'] ? $change : $competingRenewal;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('cloud_subscription_events', 3);
        $this->assertDatabaseCount('cloud_audit_logs', 3);
        $this->assertDatabaseCount('cloud_subscriptions', 1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales', 0);
        $cancel = ['operation' => 'cloud.subscription.state', 'actor_id' => $a->id, 'resource_id' => $owner->tenant_id, 'data' => ['operation_id' => (string) Str::uuid(), 'revision' => 3, 'expected_state' => 'enabled', 'state' => 'cancelled', 'expected_timezone' => 'America/Bogota', 'reason' => 'Cancelar continuidad', 'confirmed' => true]];
        $latest = CloudSubscriptionEvent::latest('revision')->firstOrFail();
        $renewAgain = ['operation' => 'cloud.subscription.renew', 'actor_id' => $b->id, 'resource_id' => $owner->tenant_id, 'data' => [...$renew['data'], 'operation_id' => (string) Str::uuid(), 'revision' => 3, 'plan_version_id' => $latest->cloud_plan_version_id, 'expected_price' => $latest->conditions['monthly_price']]];
        $continuation = $this->race([$cancel, $renewAgain]);
        $accepted = array_column($continuation, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $winner = $continuation[0]['accepted'] ? $cancel : $renewAgain;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertSame(4, CloudSubscriptionEvent::count() + CloudSubscriptionTransition::count());
        $this->assertDatabaseCount('cloud_subscriptions', 1);
        $this->assertDatabaseCount('cloud_audit_logs', 4);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales', 0);
        $license = CloudLicense::forCompany($owner->tenant_id);
        $special = ['operation' => 'cloud.license.exception', 'actor_id' => $a->id, 'resource_id' => $owner->tenant_id, 'data' => ['operation_id' => (string) Str::uuid(), 'revision' => $license['revision'], 'source_event_id' => $license['source']['period_id'], 'action' => 'set', 'resource' => 'limit:branch', 'expected_exception_id' => null, 'enabled' => null, 'limit' => 8, 'unlimited' => false, 'expected_timezone' => 'America/Bogota', 'reason' => 'Limite especial', 'confirmed' => true]];
        $competing = [...$special, 'actor_id' => $b->id, 'data' => [...$special['data'], 'operation_id' => (string) Str::uuid(), 'limit' => 9]];
        $results = $this->race([$special, $competing]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $winner = $results[0]['accepted'] ? $special : $competing;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('cloud_license_exceptions', 1);
        $this->assertDatabaseCount('cloud_audit_logs', 5);
        $this->assertSame(5, CloudLicense::forCompany($owner->tenant_id)['revision']);

    }

    public function test_grace_and_cancellation_race_share_revision_without_creating_a_paid_period(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Grace', 'business_type' => 'restaurant', 'branch_name' => 'Main', 'name' => 'Owner', 'email' => 'grace-race@example.test', 'password' => 'SeguraNexora123!']);
        $a = CloudUser::create(['name' => 'A', 'email' => 'grace-a@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $b = CloudUser::create(['name' => 'B', 'email' => 'grace-b@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $plan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $a->id]);
        $terms = ['name' => 'Plan', 'state' => 'active', 'currency' => 'COP', 'monthly_price' => '100.10', 'annual_price' => null, 'trial_days' => 0, 'branch_limit' => 1, 'employee_limit' => 1, 'terminal_limit' => 1, 'modules' => ['pos']];
        $version = CloudPlanVersion::create(['cloud_plan_id' => $plan->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => $terms, 'reason' => 'Fixture', 'created_by' => $a->id, 'created_at' => now()]);
        $root = CloudSubscription::create(['tenant_id' => $owner->tenant_id, 'public_id' => (string) Str::uuid(), 'created_by' => $a->id, 'created_at' => now()]);
        $period = CloudSubscriptionEvent::create(['tenant_id' => $owner->tenant_id, 'cloud_subscription_id' => $root->id, 'cloud_plan_id' => $plan->id, 'cloud_plan_version_id' => $version->id, 'revision' => 1, 'schema_version' => 1, 'kind' => 'assigned', 'cycle' => 'monthly', 'company_name' => 'Grace', 'currency' => 'COP', 'amount' => '100.10', 'timezone' => 'America/Bogota', 'starts_at' => '2020-01-01 00:00:00', 'ends_at' => '2020-02-01 00:00:00', 'conditions' => $terms, 'reason' => 'Fixture vencido', 'created_by' => $a->id, 'created_at' => now()]);
        $grace = ['operation' => 'cloud.subscription.grace', 'actor_id' => $a->id, 'resource_id' => $owner->tenant_id, 'data' => ['operation_id' => (string) Str::uuid(), 'revision' => 1, 'source_event_id' => $period->id, 'days' => 2, 'expected_timezone' => 'America/Bogota', 'reason' => 'Gracia', 'confirmed' => true]];
        $cancel = ['operation' => 'cloud.subscription.state', 'actor_id' => $b->id, 'resource_id' => $owner->tenant_id, 'data' => ['operation_id' => (string) Str::uuid(), 'revision' => 1, 'expected_state' => 'enabled', 'state' => 'cancelled', 'expected_timezone' => 'America/Bogota', 'reason' => 'Cancelar', 'confirmed' => true]];
        $results = $this->race([$grace, $cancel]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $winner = $results[0]['accepted'] ? $grace : $cancel;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertSame(2, CloudSubscriptionState::snapshot($root)['revision']);
        $this->assertSame(1, CloudSubscriptionGrace::count() + CloudSubscriptionTransition::count());
        $this->assertDatabaseCount('cloud_subscription_events', 1);
        $this->assertDatabaseCount('cloud_audit_logs', 1);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_competing_cloud_branch_expansions_cannot_exceed_the_contracted_capacity(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Company', 'business_type' => 'restaurant', 'branch_name' => 'Main', 'name' => 'Owner', 'email' => 'subscription-race@example.test', 'password' => 'SeguraNexora123!']);
        $a = CloudUser::create(['name' => 'A', 'email' => 'sub-a@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $b = CloudUser::create(['name' => 'B', 'email' => 'sub-b@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $plan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $a->id]);
        $version = CloudPlanVersion::create(['cloud_plan_id' => $plan->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => ['name' => 'Plan', 'state' => 'active', 'visible' => false, 'currency' => 'COP', 'monthly_price' => '100.10', 'annual_price' => null, 'trial_days' => 0, 'branch_limit' => 2, 'employee_limit' => 1, 'terminal_limit' => 1, 'modules' => ['pos', 'multi_branch']], 'reason' => 'Fixture', 'created_by' => $a->id, 'created_at' => now()]);

        $root = CloudSubscription::create(['tenant_id' => $owner->tenant_id, 'public_id' => (string) Str::uuid(), 'created_by' => $a->id, 'created_at' => now()]);
        CloudSubscriptionEvent::create(['tenant_id' => $owner->tenant_id, 'cloud_subscription_id' => $root->id, 'cloud_plan_id' => $plan->id, 'cloud_plan_version_id' => $version->id, 'revision' => 1, 'schema_version' => 1, 'kind' => 'assigned', 'cycle' => 'monthly', 'company_name' => 'Company', 'conditions' => $version->conditions, 'amount' => '100.10', 'currency' => 'COP', 'timezone' => 'America/Bogota', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'reason' => 'Fixture', 'created_by' => $a->id, 'created_at' => now()]);
        $job = ['operation' => 'cloud.branch.create', 'actor_id' => $a->id, 'resource_id' => $owner->tenant_id, 'data' => ['operation_id' => (string) Str::uuid(), 'reason' => 'Alta', 'confirmed' => true, 'name' => 'Norte', 'code' => 'NORTE']];
        $other = [...$job, 'actor_id' => $b->id, 'data' => [...$job['data'], 'operation_id' => (string) Str::uuid(), 'code' => 'SUR']];
        $results = $this->race([$job, $other]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('branches', 2);
        $this->assertDatabaseCount('cash_registers', 2);
        $this->assertDatabaseCount('cloud_audit_logs', 1);
        $winner = $results[0]['accepted'] ? $job : $other;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('branches', 2);
        $this->assertDatabaseCount('cash_registers', 2);
    }

    public function test_competing_employee_expansions_cannot_exceed_the_contracted_capacity(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Company', 'business_type' => 'restaurant', 'branch_name' => 'Main', 'name' => 'Owner', 'email' => 'subscription-race@example.test', 'password' => 'SeguraNexora123!']);
        $a = CloudUser::create(['name' => 'A', 'email' => 'sub-a@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $b = CloudUser::create(['name' => 'B', 'email' => 'sub-b@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $plan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $a->id]);
        $version = CloudPlanVersion::create(['cloud_plan_id' => $plan->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => ['name' => 'Plan', 'state' => 'active', 'visible' => false, 'currency' => 'COP', 'monthly_price' => '100.10', 'annual_price' => null, 'trial_days' => 0, 'branch_limit' => 2, 'employee_limit' => 1, 'terminal_limit' => 1, 'modules' => ['pos', 'employees']], 'reason' => 'Fixture', 'created_by' => $a->id, 'created_at' => now()]);

        $root = CloudSubscription::create(['tenant_id' => $owner->tenant_id, 'public_id' => (string) Str::uuid(), 'created_by' => $a->id, 'created_at' => now()]);
        CloudSubscriptionEvent::create(['tenant_id' => $owner->tenant_id, 'cloud_subscription_id' => $root->id, 'cloud_plan_id' => $plan->id, 'cloud_plan_version_id' => $version->id, 'revision' => 1, 'schema_version' => 1, 'kind' => 'assigned', 'cycle' => 'monthly', 'company_name' => 'Company', 'conditions' => $version->conditions, 'amount' => '100.10', 'currency' => 'COP', 'timezone' => 'America/Bogota', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'reason' => 'Fixture', 'created_by' => $a->id, 'created_at' => now()]);
        $role = DB::table('roles')->where('tenant_id', $owner->tenant_id)->where('is_owner', false)->value('id');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $job = ['operation' => 'employee.save', 'actor_id' => $owner->id, 'resource_id' => null, 'data' => ['idempotency_key' => (string) Str::uuid(), 'name' => 'Empleado', 'email' => 'seat-a@example.test', 'role_id' => $role, 'branch_ids' => [$branch], 'is_active' => true, 'password' => 'EmpleadoSeguro123']];
        $other = [...$job, 'data' => [...$job['data'], 'idempotency_key' => (string) Str::uuid(), 'email' => 'seat-b@example.test']];
        $results = $this->race([$job, $other]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('idempotency_records', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'employee.saved')->count());
        $winner = $results[0]['accepted'] ? $job : $other;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('idempotency_records', 1);
    }

    public function test_competing_terminal_expansions_cannot_exceed_the_contracted_capacity(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Company', 'business_type' => 'restaurant', 'branch_name' => 'Main', 'name' => 'Owner', 'email' => 'subscription-race@example.test', 'password' => 'SeguraNexora123!']);
        $a = CloudUser::create(['name' => 'A', 'email' => 'sub-a@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $b = CloudUser::create(['name' => 'B', 'email' => 'sub-b@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $plan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $a->id]);
        $version = CloudPlanVersion::create(['cloud_plan_id' => $plan->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => ['name' => 'Plan', 'state' => 'active', 'visible' => false, 'currency' => 'COP', 'monthly_price' => '100.10', 'annual_price' => null, 'trial_days' => 0, 'branch_limit' => 2, 'employee_limit' => 1, 'terminal_limit' => 1, 'modules' => ['pos']], 'reason' => 'Fixture', 'created_by' => $a->id, 'created_at' => now()]);

        $root = CloudSubscription::create(['tenant_id' => $owner->tenant_id, 'public_id' => (string) Str::uuid(), 'created_by' => $a->id, 'created_at' => now()]);
        CloudSubscriptionEvent::create(['tenant_id' => $owner->tenant_id, 'cloud_subscription_id' => $root->id, 'cloud_plan_id' => $plan->id, 'cloud_plan_version_id' => $version->id, 'revision' => 1, 'schema_version' => 1, 'kind' => 'assigned', 'cycle' => 'monthly', 'company_name' => 'Company', 'conditions' => $version->conditions, 'amount' => '100.10', 'currency' => 'COP', 'timezone' => 'America/Bogota', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'reason' => 'Fixture', 'created_by' => $a->id, 'created_at' => now()]);
        $role = DB::table('roles')->where('tenant_id', $owner->tenant_id)->where('is_owner', false)->value('id');
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $job = ['operation' => 'terminal.save', 'actor_id' => $owner->id, 'resource_id' => null, 'data' => ['idempotency_key' => (string) Str::uuid(), 'name' => 'Caja A', 'branch_id' => $branch, 'is_active' => true]];
        $other = [...$job, 'data' => [...$job['data'], 'idempotency_key' => (string) Str::uuid(), 'name' => 'Caja B']];
        $results = $this->race([$job, $other]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('pos_terminals', 1);
        $this->assertDatabaseCount('idempotency_records', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'terminal.saved')->count());
        $winner = $results[0]['accepted'] ? $job : $other;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('pos_terminals', 1);
        $this->assertDatabaseCount('idempotency_records', 1);
    }

    public function test_competing_terminal_binding_commands_issue_one_current_credential(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Company', 'business_type' => 'restaurant', 'branch_name' => 'Main', 'name' => 'Owner', 'email' => 'binding-race@example.test', 'password' => 'SeguraNexora123!']);
        $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $terminal = app(TenantContext::class)->run($owner->tenant_id, fn () => app(ManagePosTerminal::class)->execute($owner, ['idempotency_key' => (string) Str::uuid(), 'name' => 'Caja', 'branch_id' => $branch, 'is_active' => true]));
        $job = ['operation' => 'terminal.binding', 'actor_id' => $owner->id, 'resource_id' => $terminal->id, 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'action' => 'bind', 'reason' => 'Vincular equipo', 'confirmed' => true]];
        $other = [...$job, 'data' => [...$job['data'], 'idempotency_key' => (string) Str::uuid()]];
        $results = $this->race([$job, $other]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('pos_terminal_bindings', 1);
        $this->assertSame(2, DB::table('pos_terminals')->value('revision'));
        $winner = $results[0]['accepted'] ? $job : $other;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('pos_terminal_bindings', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'terminal.binding.bound')->count());
    }
}
