<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\EmployeeShift;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class EmployeeAttendanceConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_concurrent_attendance_entry_exit_and_shift_cancel_preserve_one_observation(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Asistencia SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'attendance-sql@example.test', 'password' => 'SeguraNexora123']);
        [$branch, $other, $employee, $shift] = app(TenantContext::class)->run($actor->tenant_id, function () use ($actor) {
            $branch = Branch::firstOrFail()->id;
            $other = Branch::create(['code' => 'OTRA', 'name' => 'Otra sede', 'is_active' => true])->id;
            $employee = User::forceCreate(['tenant_id' => $actor->tenant_id, 'role_id' => Role::where('name', 'Cocinero')->firstOrFail()->id, 'name' => 'Chef', 'email' => 'attendance-sql-chef@example.test', 'password' => 'EmpleadoSeguro123', 'is_active' => true, 'all_branches' => false, 'employee_revision' => 1]);
            $employee->branches()->syncWithPivotValues([$branch, $other], ['tenant_id' => $actor->tenant_id]);
            $start = CarbonImmutable::now(config('app.timezone'))->addHour()->startOfSecond();
            $timezone = collect(['UTC', 'America/Bogota', 'Pacific/Honolulu'])->first(fn ($zone) => CarbonImmutable::now($zone)->format('Y-m-d') === $start->setTimezone($zone)->format('Y-m-d'));
            $shift = EmployeeShift::create(['branch_id' => $branch, 'employee_id' => $employee->id, 'actor_id' => $actor->id, 'employee_revision' => 1, 'revision' => 1, 'employee_name' => $employee->name, 'timezone' => $timezone, 'starts_at' => $start, 'ends_at' => $start->addHours(4), 'reason' => 'Fixture de turno futuro', 'created_at' => now()]);

            return [$branch, $other, $employee->id, $shift->id];
        });
        $body = ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'employee_id' => $employee, 'employee_revision' => 1, 'expected_timezone' => 'America/Bogota', 'reason' => 'Presencia confirmada', 'confirmed_present' => true];
        $first = ['operation' => 'attendance.enter', 'actor_id' => $actor->id, 'resource_id' => null, 'data' => $body];
        $second = [...$first, 'data' => [...$body, 'idempotency_key' => (string) Str::uuid(), 'branch_id' => $other]];
        $results = $this->race([$first, $second]);
        $accepted = array_column($results, 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = array_search(true, $accepted, true);
        $job = [$first, $second][$winner];
        $this->assertSame([true, true], array_column($this->race([$job, $job]), 'accepted'));
        $entry = $results[$winner]['id'];
        $leave = ['operation' => 'attendance.leave', 'actor_id' => $actor->id, 'resource_id' => $entry, 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reason' => 'Salida confirmada', 'confirmed_departure' => true]];
        $otherLeave = [...$leave, 'data' => [...$leave['data'], 'idempotency_key' => (string) Str::uuid()]];
        $accepted = array_column($this->race([$leave, $otherLeave]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('employee_attendances', 1);
        $this->assertDatabaseCount('employee_attendance_exits', 1);
        $this->assertDatabaseCount('employee_attendance_opens', 0);
        $linked = [...$first, 'data' => [...$body, 'idempotency_key' => (string) Str::uuid(), 'employee_shift_id' => $shift, 'shift_revision' => 1]];
        $cancel = ['operation' => 'shift.cancel', 'actor_id' => $actor->id, 'resource_id' => $shift, 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reason' => 'Cancelacion autorizada']];
        $results = $this->race([$linked, $cancel]);
        $accepted = array_column($results, 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $this->assertDatabaseCount('employee_attendances', $accepted[0] ? 2 : 1);
        $this->assertDatabaseCount('employee_shift_cancellations', $accepted[1] ? 1 : 0);
        $this->assertDatabaseCount('employee_attendance_opens', $accepted[0] ? 1 : 0);
        $this->assertDatabaseCount('cash_movements', 0);
    }
}
