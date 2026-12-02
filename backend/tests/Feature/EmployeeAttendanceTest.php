<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\EmployeeAttendance;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmployeeAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $employee;

    private int $branch;

    private int $otherBranch;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-02T08:10:00-05:00'));
        $this->owner = $this->company('attendance@example.test');
        [$this->branch, $this->otherBranch, $this->employee] = $this->scope(function () {
            $branch = Branch::firstOrFail()->id;
            $other = Branch::create(['code' => 'OTRA', 'name' => 'Otra sede', 'is_active' => true])->id;
            $employee = User::forceCreate(['tenant_id' => $this->owner->tenant_id, 'role_id' => Role::where('name', 'Cocinero')->firstOrFail()->id, 'name' => 'Chef', 'email' => 'attendance-chef@example.test', 'password' => 'EmpleadoSeguro123', 'is_active' => true, 'all_branches' => false, 'employee_revision' => 1]);
            $employee->branches()->syncWithPivotValues([$branch, $other], ['tenant_id' => $this->owner->tenant_id]);

            return [$branch, $other, $employee];
        });
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
    }

    private function company(string $email): User
    {
        return app(RegisterCompany::class)->execute(['company_name' => 'Asistencia', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => $email, 'password' => 'SeguraNexora123']);
    }

    private function scope(callable $callback): mixed
    {
        return app(TenantContext::class)->run($this->owner->tenant_id, $callback);
    }

    private function body(array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'employee_id' => $this->employee->id, 'employee_revision' => 1, 'expected_timezone' => 'America/Bogota', 'confirmed_present' => true, 'reason' => 'Presencia observada por supervisor', ...$extra];
    }

    private function leaveBody(array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'confirmed_departure' => true, 'reason' => 'Salida observada por supervisor', ...$extra];
    }

    private function shift(): array
    {
        return $this->postJson('/api/v1/employee-shifts', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'employee_id' => $this->employee->id, 'employee_revision' => 1, 'expected_timezone' => 'America/Bogota', 'starts_at' => '2026-12-02T09:00:00-05:00', 'ends_at' => '2026-12-02T17:00:00-05:00', 'reason' => 'Planificacion autorizada'])->assertCreated()->json('data');
    }

    private function listUrl(string $from = '2026-12-02', string $to = '2026-12-03', string $timezone = 'America/Bogota'): string
    {
        return '/api/v1/employee-attendances?'.http_build_query(['branch_id' => $this->branch, 'from' => $from, 'to' => $to, 'expected_timezone' => $timezone]);
    }

    public function test_attendance_observes_server_time_preserves_entry_and_closes_after_access_changes(): void
    {
        $shift = $this->shift();
        $body = $this->body(['employee_shift_id' => $shift['id'], 'shift_revision' => 1]);
        $entry = $this->postJson('/api/v1/employee-attendances', $body)->assertCreated()->assertJsonPath('data.started_at', '2026-12-02T13:10:00.000000Z')->json('data');
        $this->postJson('/api/v1/employee-attendances', $body)->assertCreated()->assertJsonPath('data.id', $entry['id']);
        $this->postJson('/api/v1/employee-shifts/'.$shift['id'].'/cancel', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reason' => 'No permitido con presencia'])->assertConflict();
        $this->getJson($this->listUrl('2026-12-04', '2026-12-04'))->assertOk()->assertJsonCount(0, 'data');
        $this->scope(function () {
            $this->employee->forceFill(['is_active' => false, 'employee_revision' => 2])->save();
            $this->employee->branches()->detach();
        });
        $this->owner->tenant()->update(['timezone' => 'America/New_York']);
        $this->travelTo(CarbonImmutable::parse('2026-12-03T01:00:00-05:00'));
        $this->postJson('/api/v1/employee-attendances', $body)->assertCreated();
        $leave = $this->leaveBody();
        $url = '/api/v1/employee-attendances/'.$entry['id'].'/leave';
        $this->postJson($url, $leave)->assertOk()->assertJsonPath('data.elapsed_seconds', 60600)->assertJsonPath('data.ended_at', '2026-12-03T06:00:00.000000Z');
        $this->postJson($url, $leave)->assertOk();
        $this->postJson($url, $this->leaveBody())->assertConflict();
        $this->getJson($this->listUrl('2026-12-02', '2026-12-03', 'America/New_York'))->assertOk()->assertJsonPath('data.0.started_at', '2026-12-02T13:10:00.000000Z')->assertJsonPath('data.0.timezone', 'America/Bogota')->assertJsonPath('data.0.departure.elapsed_seconds', 60600);
        $this->assertDatabaseCount('employee_attendance_opens', 0);
        $this->assertDatabaseCount('employee_attendances', 1);
        $this->assertDatabaseCount('employee_attendance_exits', 1);
        foreach (['cash_movements', 'sales', 'payments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->scope(function () use ($entry) {
            $this->expectException(\LogicException::class);
            EmployeeAttendance::findOrFail($entry['id'])->update(['employee_name' => 'Cambiado']);
        });
    }

    public function test_attendance_rejects_duplicate_open_global_invalid_shift_revision_and_client_timestamps(): void
    {
        foreach ([['employee_revision' => 2], ['expected_timezone' => 'UTC']] as $change) {
            $this->postJson('/api/v1/employee-attendances', $this->body($change))->assertConflict();
        }
        foreach ([['started_at' => '2020-01-01'], ['ended_at' => '2030-01-01'], ['elapsed_seconds' => 100], ['tenant_id' => $this->owner->tenant_id], ['confirmed_present' => false]] as $change) {
            $this->postJson('/api/v1/employee-attendances', $this->body($change))->assertUnprocessable();
        }
        $shift = $this->shift();
        $this->postJson('/api/v1/employee-attendances', $this->body(['employee_shift_id' => $shift['id'], 'shift_revision' => 2]))->assertConflict();
        $this->postJson('/api/v1/employee-attendances', $this->body(['branch_id' => $this->otherBranch, 'employee_shift_id' => $shift['id'], 'shift_revision' => 1]))->assertNotFound();
        $this->postJson('/api/v1/employee-shifts/'.$shift['id'].'/cancel', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reason' => 'Cambio autorizado'])->assertOk();
        $this->postJson('/api/v1/employee-attendances', $this->body(['employee_shift_id' => $shift['id'], 'shift_revision' => 1]))->assertConflict();
        $entry = $this->postJson('/api/v1/employee-attendances', $this->body())->assertCreated()->json('data');
        $this->postJson('/api/v1/employee-attendances', $this->body(['branch_id' => $this->otherBranch]))->assertConflict();
        $this->postJson('/api/v1/employee-attendances/'.$entry['id'].'/leave', $this->leaveBody(['confirmed_departure' => false]))->assertUnprocessable();
        $this->getJson('/api/v1/employee-attendances/employees?branch_id='.$this->branch)->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.email');
        $this->getJson($this->listUrl('2026-01-01', '2026-12-03'))->assertUnprocessable();
    }

    public function test_attendance_audit_failures_roll_back_entry_projection_exit_and_idempotency(): void
    {
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && str_starts_with($log->action, 'employee.attendance.')) {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->body();
        $this->postJson('/api/v1/employee-attendances', $body)->assertServerError();
        $this->assertDatabaseCount('employee_attendances', 0);
        $this->assertDatabaseCount('employee_attendance_opens', 0);
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $fail = false;
        $entry = $this->postJson('/api/v1/employee-attendances', $body)->assertCreated()->json('data');
        $leave = $this->leaveBody();
        $fail = true;
        $this->postJson('/api/v1/employee-attendances/'.$entry['id'].'/leave', $leave)->assertServerError();
        $this->assertDatabaseCount('employee_attendance_exits', 0);
        $this->assertDatabaseCount('employee_attendance_opens', 1);
        $fail = false;
        $this->postJson('/api/v1/employee-attendances/'.$entry['id'].'/leave', $leave)->assertOk()->assertJsonPath('data.elapsed_seconds', 0);
        $this->postJson('/api/v1/employee-attendances', $this->body())->assertCreated();
        $this->assertDatabaseCount('employee_attendances', 2);
        $this->assertDatabaseCount('employee_attendance_exits', 1);
        $this->assertDatabaseCount('employee_attendance_opens', 1);
        $this->travelTo(CarbonImmutable::parse('2026-12-03T00:00:00-05:00'));
        $latest = $this->scope(fn () => EmployeeAttendance::latest('id')->firstOrFail()->id);
        $this->postJson('/api/v1/employee-attendances/'.$latest.'/leave', $this->leaveBody())->assertOk();
        $midnight = $this->postJson('/api/v1/employee-attendances', $this->body())->assertCreated()->json('data.id');
        $this->postJson('/api/v1/employee-attendances/'.$midnight.'/leave', $this->leaveBody())->assertOk();
        $this->getJson($this->listUrl('2026-12-03', '2026-12-03'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $midnight)->assertJsonPath('data.0.departure.elapsed_seconds', 0);
    }

    public function test_attendance_elapsed_seconds_use_real_instants_across_dst_and_reject_backward_clock(): void
    {
        $this->owner->tenant()->update(['timezone' => 'America/New_York']);
        $this->travelTo(CarbonImmutable::parse('2027-11-07T01:30:00-04:00'));
        $entry = $this->postJson('/api/v1/employee-attendances', $this->body(['expected_timezone' => 'America/New_York']))->assertCreated()->assertJsonPath('data.started_at', '2027-11-07T05:30:00.000000Z')->json('data');
        $this->travelTo(CarbonImmutable::parse('2027-11-07T01:29:00-04:00'));
        $this->postJson('/api/v1/employee-attendances/'.$entry['id'].'/leave', $this->leaveBody())->assertConflict();
        $this->assertDatabaseCount('employee_attendance_opens', 1);
        $this->travelTo(CarbonImmutable::parse('2027-11-07T01:30:00-05:00'));
        $this->postJson('/api/v1/employee-attendances/'.$entry['id'].'/leave', $this->leaveBody())->assertOk()->assertJsonPath('data.elapsed_seconds', 3600)->assertJsonPath('data.ended_at', '2027-11-07T06:30:00.000000Z');
    }

    public function test_attendance_permissions_employee_branch_and_tenant_are_guarded_on_replay(): void
    {
        $body = $this->body();
        $entry = $this->postJson('/api/v1/employee-attendances', $body)->assertCreated()->json('data');
        $originalRole = $this->owner->role_id;
        $role = $this->scope(fn () => Role::create(['name' => 'Consulta asistencia', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['team.view', 'attendance.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($this->listUrl())->assertOk();
        $this->postJson('/api/v1/employee-attendances', $body)->assertForbidden();
        $this->getJson('/api/v1/employee-attendances/employees?branch_id='.$this->branch)->assertForbidden();
        $role->permissions()->attach(Permission::where('key', 'attendance.manage')->value('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->actingAs($this->owner->fresh());
        $this->postJson('/api/v1/employee-attendances', $body)->assertCreated();
        $this->getJson('/api/v1/employee-attendances/shifts?branch_id='.$this->branch.'&employee_id='.$this->employee->id)->assertForbidden();
        $this->postJson('/api/v1/employee-attendances', [...$body, 'employee_shift_id' => 999999, 'shift_revision' => 1])->assertForbidden();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->postJson('/api/v1/employee-attendances', $body)->assertNotFound();
        $this->postJson('/api/v1/employee-attendances/'.$entry['id'].'/leave', $this->leaveBody())->assertNotFound();
        $other = $this->company('attendance-other@example.test');
        $this->actingAs($other);
        $this->postJson('/api/v1/employee-attendances/'.$entry['id'].'/leave', $this->leaveBody())->assertNotFound();
        $otherBranch = app(TenantContext::class)->run($other->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->postJson('/api/v1/employee-attendances', [...$body, 'branch_id' => $otherBranch])->assertNotFound();
        $this->assertDatabaseCount('employee_attendance_opens', 1);
    }
}
