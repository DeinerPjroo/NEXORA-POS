<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class EmployeeShiftConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_concurrent_shifts_cross_branch_and_cancellations_preserve_one_history(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Turnos SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'shift-sql@example.test', 'password' => 'SeguraNexora123']);
        [$branch, $other, $employee] = app(TenantContext::class)->run($actor->tenant_id, function () use ($actor) {
            $branch = Branch::firstOrFail()->id;
            $other = Branch::create(['code' => 'OTRA', 'name' => 'Otra sede', 'is_active' => true])->id;
            $employee = User::forceCreate(['tenant_id' => $actor->tenant_id, 'role_id' => Role::where('name', 'Cocinero')->firstOrFail()->id, 'name' => 'Chef SQL', 'email' => 'shift-sql-chef@example.test', 'password' => 'EmpleadoSeguro123', 'is_active' => true, 'all_branches' => false, 'employee_revision' => 1]);
            $employee->branches()->syncWithPivotValues([$branch, $other], ['tenant_id' => $actor->tenant_id]);

            return [$branch, $other, $employee->id];
        });
        $start = CarbonImmutable::now('America/Bogota')->addDays(2)->setTime(9, 0);
        $body = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'employee_id' => $employee, 'employee_revision' => 1, 'expected_timezone' => 'America/Bogota', 'starts_at' => $start->format('Y-m-d\\TH:i:sP'), 'ends_at' => $start->addHours(4)->format('Y-m-d\\TH:i:sP'), 'reason' => 'Turno confirmado'];
        $jobs = [
            ['operation' => 'shift.create', 'actor_id' => $actor->id, 'resource_id' => null, 'data' => $body],
            ['operation' => 'shift.create', 'actor_id' => $actor->id, 'resource_id' => null, 'data' => [...$body, 'idempotency_key' => (string) Str::uuid(), 'branch_id' => $other]],
        ];
        $results = $this->race($jobs);
        $accepted = array_column($results, 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = array_search(true, $accepted, true);
        $this->assertSame([true, true], array_column($this->race([$jobs[$winner], $jobs[$winner]]), 'accepted'));
        $shiftId = $results[$winner]['id'];
        $cancel = ['operation' => 'shift.cancel', 'actor_id' => $actor->id, 'resource_id' => $shiftId, 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reason' => 'Reprogramacion autorizada']];
        $otherCancel = [...$cancel, 'data' => [...$cancel['data'], 'idempotency_key' => (string) Str::uuid()]];
        $accepted = array_column($this->race([$cancel, $otherCancel]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('employee_shifts', 1);
        $this->assertDatabaseCount('employee_shift_cancellations', 1);
        $job = [...$jobs[0], 'data' => [...$body, 'idempotency_key' => (string) Str::uuid()]];
        $this->assertSame([true, true], array_column($this->race([$job, $job]), 'accepted'));
        $this->assertDatabaseCount('employee_shifts', 2);
        $this->assertDatabaseCount('cash_movements', 0);
    }
}
