<?php

namespace Tests\Feature;

use App\Domains\Cash\CashOperations;
use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Cloud\CloudLicense;
use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Cloud\CommercialServiceContext;
use App\Domains\Development\HistoricalSimulation;
use App\Domains\Development\RestaurantSimulationPlan;
use App\Domains\Development\SimulationDirectory;
use App\Domains\Development\SimulationJournal;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Orders\CreateOrder;
use App\Domains\Sales\CollectCash;
use App\Domains\Tenancy\TenantContext;
use App\Models\Category;
use App\Models\CloudPlan;
use App\Models\CloudPlanVersion;
use App\Models\CloudSubscription;
use App\Models\CloudSubscriptionEvent;
use App\Models\CloudUser;
use App\Models\Product;
use App\Models\SalesSetting;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RestaurantSimulationPreflightTest extends TestCase
{
    public function test_dry_run_blocks_uncovered_history_without_writes_and_refuses_production(): void
    {
        // Fresh schema provisioned by test-mysql.php; migrate ONLY, never fresh/reset/wipe/truncate.
        $this->assertSame((string) \NexoraTestDatabaseIdentity::PORT, (string) config('database.connections.'.config('database.default').'.port'));
        Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Louis Pizza', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Sim Owner', 'email' => 'simulation-pilot@example.test', 'password' => bin2hex(random_bytes(24))]);
        $this->assertSame(1, $owner->tenant_id);
        $branch = DB::table('branches')->where('tenant_id', 1)->value('id');
        $cloud = CloudUser::create(['name' => 'Synthetic', 'email' => 'simulation-cloud@example.test', 'password' => bin2hex(random_bytes(24)), 'role' => 'owner', 'is_active' => true]);
        $plan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $cloud->id]);
        $conditions = ['name' => 'Synthetic demo', 'modules' => ['pos', 'cash', 'pickup', 'customers', 'inventory', 'purchasing'], 'module_labels' => ['pos' => 'POS', 'cash' => 'Caja']];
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

        $this->assertSame(0, Artisan::call('nexora:simulation-plan', [...$arguments, '--historical-development' => true, '--actor' => $owner->id]));
        $authorized = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([], $authorized['preflight']['blockers']);
        $this->assertSame('active', $authorized['preflight']['development_authorization']['coverage_state']);
        $this->assertSame(0, $authorized['business_records_written']);
        $this->assertFalse($authorized['execution_implemented']);
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->count());
        }
        $simulation = app(HistoricalSimulation::class);
        $historical = $today->subDays(20)->setHour(12);
        $planData = $report['plan'];
        $contractBefore = DB::table('cloud_subscription_events')->get()->toJson();
        $product = app(TenantContext::class)->run(1, function () {
            $category = Category::create(['name' => 'SIMULADO', 'color' => '#123456']);
            SalesSetting::firstOrFail()->forceFill(['configured' => true, 'tax_mode' => 'none'])->save();

            return Product::create(['name' => 'SIMULADO pizza', 'sku' => 'SIM-PIZZA', 'category_id' => $category->id, 'sale_price' => '28000', 'is_active' => true, 'is_available' => true]);
        });
        $result = $simulation->run($owner, $planData, $historical, function () use ($owner, $branch, $historical, $product) {
            $this->assertTrue(HistoricalSimulation::requiresCommercialClock());
            HistoricalSimulation::at($historical->addDay(), function () use ($historical) {
                $this->assertTrue(CarbonImmutable::now()->equalTo($historical->addDay()));
            });
            $this->assertTrue(CarbonImmutable::now()->equalTo($historical));
            try {
                HistoricalSimulation::at($historical->addYears(2), fn () => $this->fail('Outside period entered'));
                $this->fail('Outside period accepted');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('fuera del lote', $e->getMessage());
            }
            $this->assertTrue(CarbonImmutable::now()->equalTo($historical));
            try {
                CloudPaymentCapabilities::assertAllowed(['verification'], 'verification');
                $this->fail('Frozen capability overrode current terms');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            try {
                CommercialServiceContext::assertContinuation(1, null, 'memberships');
                $this->fail('Legacy continuation overrode current terms');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            $license = CloudLicense::forCompany(1);
            $this->assertSame('active', $license['coverage_state']);
            $this->assertTrue(CarbonImmutable::parse($license['evaluated_at'])->greaterThan($historical));
            $this->assertTrue(CarbonImmutable::now()->equalTo($historical));
            $journal = app(SimulationJournal::class);
            $payload = ['branch_id' => (int) $branch, 'name' => 'SIMULADO pilot', 'code' => 'SIM-PILOT'];
            $create = fn ($key, $data) => app(CashOperations::class)->createRegister($owner, [...$data, 'idempotency_key' => $key]);
            $register = $journal->step('register', $payload, $create);
            $replay = $journal->step('register', array_reverse($payload, true), fn () => throw new \RuntimeException('Replay executed twice'));
            $this->assertSame($register->id, $replay->id);
            try {
                $journal->step('register', [...$payload, 'name' => 'Changed'], $create);
                $this->fail('Changed replay accepted');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('otro contenido', $e->getMessage());
            }
            $session = $journal->step('open', ['register' => $register->id], fn ($key) => app(CashOperations::class)->open($owner, $register, ['idempotency_key' => $key, 'currency' => 'COP', 'opening_amount' => '100000']));
            $this->assertTrue($session->opened_at->equalTo($historical));
            $order = $journal->step('order', ['product' => $product->id], fn ($key) => app(CreateOrder::class)->execute($owner, [
                'idempotency_key' => $key, 'branch_id' => (int) $branch, 'currency' => 'COP', 'channel' => 'takeaway', 'reference' => 'SIMULADO',
                'items' => [['product_id' => $product->id, 'quantity' => 2, 'product_revision' => 1, 'expected_unit_price' => '28000']],
            ]));
            $collect = fn ($key) => app(CollectCash::class)->execute($owner, $order, [
                'idempotency_key' => $key, 'cash_session_id' => $session->id, 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 1,
                'discount_amount' => '0', 'expected_total' => '56000', 'received_amount' => '60000',
            ]);
            $sale = $journal->step('collect', ['order' => $order->id], $collect);
            $this->assertSame('56000.0000', $sale->total);
            $this->assertSame(1, $sale->payments()->count());
            $this->assertSame('4000.0000', $sale->payments()->firstOrFail()->change_amount);
            $this->assertSame($sale->id, $journal->step('collect', ['order' => $order->id], fn () => throw new \RuntimeException('Duplicate payment'))->id);
            $this->assertSame(1, $sale->payments()->count());
            $session->refresh();
            $this->assertSame('156000.0000', $session->expected_amount);
            $this->assertTrue($sale->created_at->equalTo($historical));
            foreach ([MessageSending::class, RequestSending::class, NotificationSending::class] as $event) {
                try {
                    Event::dispatch($event);
                    $this->fail('External transport accepted');
                } catch (\LogicException $e) {
                    $this->assertStringContainsString('Comunicacion externa', $e->getMessage());
                }
            }
            $closed = $journal->step('close', ['session' => $session->id], fn ($key) => app(CashOperations::class)->close($owner, $session, ['idempotency_key' => $key, 'revision' => $session->revision, 'counted_amount' => '156000', 'closing_note' => 'SIMULADO']));
            $this->assertSame('0.0000', $closed->difference);
            $this->assertSame('closed', $closed->status);
            $this->assertNull($register->fresh()->active_session_id);
            $count = DB::table('cash_registers')->count();
            try {
                $journal->step('rollback', ['branch' => $branch], function ($key) use ($owner, $branch) {
                    app(CashOperations::class)->createRegister($owner, ['branch_id' => $branch, 'name' => 'Rollback', 'code' => 'ROLLBACK', 'idempotency_key' => $key]);
                    throw new \RuntimeException('Synthetic interruption');
                });
                $this->fail('Interruption swallowed');
            } catch (\RuntimeException $e) {
                $this->assertSame('Synthetic interruption', $e->getMessage());
            }
            $this->assertSame($count, DB::table('cash_registers')->count());
            try {
                CloudEntitlements::assertModuleChange(1, 'memberships');
                $this->fail('Missing module accepted');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            $directory = app(SimulationDirectory::class)->prepare($owner, 2, 2, 2);
            $this->assertCount(2, $directory['customers']);
            $this->assertCount(2, $directory['inventory_items']);
            $this->assertCount(2, $directory['suppliers']);
            $this->assertSame($directory, app(SimulationDirectory::class)->prepare($owner, 2, 2, 2));
            $this->assertSame(0, DB::table('inventory_movements')->count());

            return $register->id;
        });
        $this->assertIsInt($result);
        $this->assertFalse(CarbonImmutable::hasTestNow());
        $this->assertFalse(Carbon::hasTestNow());
        $this->assertNull(HistoricalSimulation::metadata());
        $this->assertSame($contractBefore, DB::table('cloud_subscription_events')->get()->toJson());
        $receipt = DB::table('audit_logs')->where('action', 'simulation.step')->first();
        $metadata = json_decode($receipt->metadata, true);
        $this->assertSame('SIMULADO', $metadata['simulation']['label']);
        $this->assertSame('pilot-month', $metadata['simulation']['batch']);
        $this->assertTrue(CarbonImmutable::parse($receipt->created_at)->greaterThan($historical));
        $this->assertGreaterThan(0, DB::table('audit_logs')->where('action', 'simulation.resource')->where('metadata->resource_table', 'payments')->count());
        $auditCount = DB::table('audit_logs')->count();
        $paymentCount = DB::table('payments')->count();
        $simulation->run($owner, $planData, $historical, function () {
            $orderId = DB::table('orders')->value('id');
            app(SimulationJournal::class)->step('collect', ['order' => $orderId], fn () => throw new \RuntimeException('Resume duplicated payment'));
        });
        $this->assertSame($auditCount, DB::table('audit_logs')->count());
        $this->assertSame($paymentCount, DB::table('payments')->count());
        $barrier = base_path('../.runtime/sql-race-'.bin2hex(random_bytes(8)));
        mkdir($barrier, 0700);
        $input = json_encode(['operation' => 'simulation.journal', 'actor_id' => $owner->id, 'resource_id' => 0,
            'data' => ['configuration' => $planData['configuration'], 'historical_at' => $historical->toISOString()]], JSON_THROW_ON_ERROR);
        $workers = [];
        for ($i = 0; $i < 2; $i++) {
            $process = new Process([PHP_BINARY, base_path('../scripts/test-sql-worker.php')], base_path(), [
                'NEXORA_SQL_TEST_WORKER' => '1', 'NEXORA_SQL_BARRIER' => $barrier, 'NEXORA_SQL_PARTICIPANT' => (string) $i,
            ]);
            $process->setInput($input)->setTimeout(30)->start();
            $workers[] = $process;
        }
        $deadline = microtime(true) + 10;
        while (count(glob($barrier.DIRECTORY_SEPARATOR.'ready-*')) < 2 && microtime(true) < $deadline) {
            usleep(10000);
        }
        file_put_contents($barrier.DIRECTORY_SEPARATOR.'go', '1');
        $resources = [];
        foreach ($workers as $process) {
            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertTrue($result['accepted']);
            $resources[] = $result['id'];
        }
        $this->assertSame($resources[0], $resources[1]);
        $this->assertSame(1, DB::table('cash_registers')->where('code', 'SIM-RACE')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'simulation.step')->where('metadata->step', 'race.register')->count());
        try {
            $simulation->run($owner, $planData, $historical, fn () => throw new \RuntimeException('Stop after context setup'));
            $this->fail('Interruption lost');
        } catch (\RuntimeException $e) {
            $this->assertSame('Stop after context setup', $e->getMessage());
        }
        $this->assertNull(HistoricalSimulation::metadata());
        $this->assertFalse(CarbonImmutable::hasTestNow());
        $this->assertFalse(Carbon::hasTestNow());
        $this->assertSame('null', config('broadcasting.default'));
        $stale = clone $owner;
        $stale->mfa_version = $owner->mfa_version + 1;
        try {
            $simulation->run($stale, $planData, $historical, fn () => $this->fail('Stale actor entered'));
            $this->fail('Stale credentials accepted');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('propietario', $e->getMessage());
        }
        $otherPlan = app(RestaurantSimulationPlan::class)->build([
            'tenant' => 1, 'branch' => $branch, 'from' => $planData['configuration']['from'], 'to' => $planData['configuration']['to'],
            'seed' => 'changed-seed', 'batch' => $planData['configuration']['batch'], 'daily_orders' => 90,
        ], $planData['configuration']['timezone'], HistoricalSimulation::realNow());
        try {
            $simulation->run($owner, $otherPlan, $historical, fn () => app(SimulationJournal::class)->step('new-step', [], fn () => $this->fail('Mixed batch')));
            $this->fail('Batch accepted another plan');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('otro plan', $e->getMessage());
        }
        $_SERVER['REQUEST_METHOD'] = 'POST';
        try {
            $simulation->run($owner, $planData, $historical, fn () => $this->fail('HTTP entered'));
            $this->fail('HTTP accepted');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('HTTP', $e->getMessage());
        } finally {
            unset($_SERVER['REQUEST_METHOD']);
        }
        $nonOwner = User::factory()->create(['tenant_id' => 1, 'role_id' => DB::table('roles')->where('tenant_id', 1)->where('name', 'Cajero')->value('id')]);
        try {
            $simulation->run($nonOwner, $planData, $historical, fn () => $this->fail('Cashier entered'));
            $this->fail('Cashier accepted');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('propietario', $e->getMessage());
        }
        $this->app->detectEnvironment(fn () => 'production');
        try {
            $simulation->run($owner, $planData, $historical, fn () => $this->fail('Production entered'));
            $this->fail('Production accepted');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('consola', $e->getMessage());
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }
}
