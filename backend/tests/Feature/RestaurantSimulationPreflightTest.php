<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Models\CloudPlan;
use App\Models\CloudPlanVersion;
use App\Models\CloudSubscription;
use App\Models\CloudSubscriptionEvent;
use App\Models\CloudUser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantSimulationPreflightTest extends TestCase
{
    public function test_dry_run_blocks_uncovered_history_without_writes_and_refuses_production(): void
    {
        // Fresh schema provisioned by test-mysql.php; migrate ONLY, never fresh/reset/wipe/truncate.
        $this->assertSame('3320', (string) config('database.connections.'.config('database.default').'.port'));
        Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Louis Pizza', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Sim Owner', 'email' => 'simulation-pilot@example.test', 'password' => bin2hex(random_bytes(24))]);
        $this->assertSame(1, $owner->tenant_id);
        $branch = DB::table('branches')->where('tenant_id', 1)->value('id');
        $cloud = CloudUser::create(['name' => 'Synthetic', 'email' => 'simulation-cloud@example.test', 'password' => bin2hex(random_bytes(24)), 'role' => 'owner', 'is_active' => true]);
        $plan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $cloud->id]);
        $conditions = ['name' => 'Synthetic demo', 'modules' => ['pos', 'cash'], 'module_labels' => ['pos' => 'POS', 'cash' => 'Caja']];
        $version = CloudPlanVersion::create(['cloud_plan_id' => $plan->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => $conditions, 'created_by' => $cloud->id, 'reason' => 'Fixture', 'created_at' => now()]);
        $root = CloudSubscription::create(['public_id' => (string) Str::uuid(), 'tenant_id' => 1, 'created_by' => $cloud->id, 'created_at' => now()]);
        CloudSubscriptionEvent::create(['tenant_id' => 1, 'cloud_subscription_id' => $root->id, 'cloud_plan_id' => $plan->id, 'cloud_plan_version_id' => $version->id, 'revision' => 1, 'schema_version' => 1, 'kind' => 'assigned', 'cycle' => 'annual', 'company_name' => 'Louis Pizza', 'currency' => 'COP', 'amount' => '0', 'timezone' => 'America/Bogota', 'starts_at' => now()->subHour(), 'ends_at' => now()->addYear(), 'conditions' => $conditions, 'reason' => 'Fixture', 'created_by' => $cloud->id, 'created_at' => now()]);
        $today = CarbonImmutable::now('America/Bogota')->startOfDay();
        $arguments = ['--tenant' => 1, '--branch' => $branch, '--from' => $today->subDays(30)->toDateString(), '--to' => $today->subDay()->toDateString(), '--seed' => 'pilot-3320', '--batch' => 'pilot-month', '--daily-orders' => 90, '--dry-run' => true, '--json' => true];
        $tables = ['orders', 'sales', 'payments', 'cash_movements', 'inventory_movements', 'cloud_subscription_events', 'audit_logs', 'idempotency_records'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->count();
        }
        $this->assertSame(1, Artisan::call('nexora:simulation-plan', $arguments));
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(2700, $report['plan']['planned_orders']);
        $this->assertSame('historical_commercial_coverage', $report['preflight']['blockers'][0]['code']);
        $this->assertSame(0, $report['business_records_written']);
        $this->assertFalse($report['execution_implemented']);
        $this->assertFalse(CarbonImmutable::hasTestNow());
        $this->assertSame(1, Artisan::call('nexora:simulation-plan', [...$arguments, '--branch' => 999999]));
        $this->assertSame(1, Artisan::call('nexora:simulation-plan', [...$arguments, '--tenant' => 2]));
        $this->app->detectEnvironment(fn () => 'production');
        try {
            $this->assertSame(1, Artisan::call('nexora:simulation-plan', $arguments));
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->count());
        }
    }
}
