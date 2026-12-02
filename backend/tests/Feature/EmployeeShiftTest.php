<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\EmployeeShift;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmployeeShiftTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    private int $otherBranch;

    private int $employee;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-02T10:00:00-05:00'));
        $this->owner = app(RegisterCompany::class)->execute(['company_name' => 'Turnos', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'shift@example.test', 'password' => 'SeguraNexora123']);
        [$this->branch, $this->otherBranch, $role] = $this->scope(fn () => [Branch::firstOrFail()->id, Branch::create(['code' => 'OTRA', 'name' => 'Otra sede', 'is_active' => true])->id, Role::where('name', 'Cocinero')->firstOrFail()->id]);
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->employee = $this->postJson('/api/v1/employees', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Chef', 'email' => 'shift-chef@example.test', 'role_id' => $role, 'is_active' => true, 'branch_ids' => [$this->branch, $this->otherBranch], 'password' => 'EmpleadoSeguro123', 'password_confirmation' => 'EmpleadoSeguro123'])->assertCreated()->json('data.id');
    }

    private function scope(callable $callback): mixed
    {
        return app(TenantContext::class)->run($this->owner->tenant_id, $callback);
    }

    private function body(array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'employee_id' => $this->employee, 'employee_revision' => 1, 'expected_timezone' => 'America/Bogota', 'starts_at' => '2026-12-03T23:00:00-05:00', 'ends_at' => '2026-12-04T01:00:00-05:00', 'reason' => 'Turno confirmado por supervisor', ...$extra];
    }

    private function listUrl(int $branch, string $from = '2026-12-03', string $to = '2026-12-04'): string
    {
        return '/api/v1/employee-shifts?'.http_build_query(['branch_id' => $branch, 'from' => $from, 'to' => $to, 'expected_timezone' => 'America/Bogota']);
    }

    public function test_shifts_preserve_history_replay_and_overnight_queries_without_attendance_or_money(): void
    {
        $body = $this->body();
        $shift = $this->postJson('/api/v1/employee-shifts', $body)->assertCreated()->assertJsonPath('data.starts_at', '2026-12-04T04:00:00.000000Z')->json('data');
        $this->postJson('/api/v1/employee-shifts', $body)->assertCreated()->assertJsonPath('data.id', $shift['id']);
        $this->postJson('/api/v1/employee-shifts', [...$body, 'reason' => 'Otro motivo'])->assertConflict();
        $this->getJson($this->listUrl($this->branch, '2026-12-03', '2026-12-03'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->listUrl($this->branch, '2026-12-04', '2026-12-04'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->listUrl($this->branch, '2026-12-05', '2026-12-05'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/employee-shifts/employees?branch_id='.$this->branch)->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.email')->assertJsonMissingPath('data.0.password');
        $cancel = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reason' => 'Cambio de programacion'];
        $url = '/api/v1/employee-shifts/'.$shift['id'].'/cancel';
        $this->postJson($url, $cancel)->assertOk();
        $this->postJson($url, $cancel)->assertOk();
        $this->postJson($url, [...$cancel, 'idempotency_key' => (string) Str::uuid()])->assertConflict();
        $this->postJson('/api/v1/employee-shifts', $this->body())->assertCreated();
        $this->getJson($this->listUrl($this->branch))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.cancellation.reason', 'Cambio de programacion');
        $this->assertDatabaseCount('employee_shift_cancellations', 1);
        foreach (['cash_movements', 'payments', 'sales'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->scope(function () use ($shift) {
            $this->expectException(\LogicException::class);
            EmployeeShift::findOrFail($shift['id'])->update(['employee_name' => 'Alterado']);
        });
    }

    public function test_shifts_reject_overlap_across_branches_stale_context_and_invalid_intervals(): void
    {
        $this->postJson('/api/v1/employee-shifts', $this->body())->assertCreated();
        $this->postJson('/api/v1/employee-shifts', $this->body(['branch_id' => $this->otherBranch]))->assertConflict();
        $this->postJson('/api/v1/employee-shifts', $this->body(['starts_at' => '2026-12-04T01:00:00-05:00', 'ends_at' => '2026-12-04T03:00:00-05:00']))->assertCreated();
        foreach ([['employee_revision' => 2], ['expected_timezone' => 'UTC']] as $change) {
            $this->postJson('/api/v1/employee-shifts', $this->body($change))->assertConflict();
        }
        foreach ([['ends_at' => '2026-12-03T23:00:00-05:00'], ['ends_at' => '2026-12-05T01:00:00-05:00'], ['starts_at' => '2026-12-01T23:00:00-05:00'], ['starts_at' => '2026-12-03T23:00:00+00:00'], ['tenant_id' => $this->owner->tenant_id]] as $change) {
            $this->postJson('/api/v1/employee-shifts', $this->body($change))->assertUnprocessable();
        }
        $this->scope(fn () => User::findOrFail($this->employee)->branches()->detach($this->otherBranch));
        $this->postJson('/api/v1/employee-shifts', $this->body(['branch_id' => $this->otherBranch, 'starts_at' => '2026-12-05T09:00:00-05:00', 'ends_at' => '2026-12-05T11:00:00-05:00']))->assertConflict();
        $this->scope(fn () => User::findOrFail($this->employee)->forceFill(['is_active' => false])->save());
        $this->postJson('/api/v1/employee-shifts', $this->body())->assertConflict();
        $this->getJson($this->listUrl($this->branch, '2026-12-01', '2027-02-01'))->assertUnprocessable();
    }

    public function test_shift_audit_failures_roll_back_creation_and_cancellation(): void
    {
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && str_starts_with($log->action, 'employee.shift.')) {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->body();
        $this->postJson('/api/v1/employee-shifts', $body)->assertServerError();
        $this->assertDatabaseCount('employee_shifts', 0);
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $fail = false;
        $shift = $this->postJson('/api/v1/employee-shifts', $body)->assertCreated()->json('data');
        $cancel = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reason' => 'Cambio de programacion'];
        $fail = true;
        $this->postJson('/api/v1/employee-shifts/'.$shift['id'].'/cancel', $cancel)->assertServerError();
        $this->assertDatabaseCount('employee_shift_cancellations', 0);
        $fail = false;
        $this->postJson('/api/v1/employee-shifts/'.$shift['id'].'/cancel', $cancel)->assertOk();
        $future = $this->postJson('/api/v1/employee-shifts', $this->body())->assertCreated()->json('data');
        $this->travelTo(CarbonImmutable::parse('2026-12-04T00:00:00-05:00'));
        $this->postJson('/api/v1/employee-shifts/'.$future['id'].'/cancel', [...$cancel, 'idempotency_key' => (string) Str::uuid()])->assertConflict();
    }

    public function test_shift_permissions_branch_employee_assignment_and_tenant_are_guarded_on_replay(): void
    {
        $body = $this->body();
        $shift = $this->postJson('/api/v1/employee-shifts', $body)->assertCreated()->json('data');
        $originalRole = $this->owner->role_id;
        $role = $this->scope(fn () => Role::create(['name' => 'Consulta turnos', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['team.view', 'shifts.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($this->listUrl($this->branch))->assertOk();
        $this->postJson('/api/v1/employee-shifts', $body)->assertForbidden();
        $this->getJson('/api/v1/employee-shifts/employees?branch_id='.$this->branch)->assertForbidden();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($this->listUrl($this->branch))->assertNotFound();
        $this->postJson('/api/v1/employee-shifts', $body)->assertNotFound();
        $this->postJson('/api/v1/employee-shifts/'.$shift['id'].'/cancel', ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'reason' => 'No autorizado'])->assertNotFound();
        $other = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'shift-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($other);
        $this->postJson('/api/v1/employee-shifts', $body)->assertNotFound();
        $otherBranch = app(TenantContext::class)->run($other->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->postJson('/api/v1/employee-shifts', [...$body, 'branch_id' => $otherBranch])->assertNotFound();
    }

    public function test_shift_dst_offsets_are_explicit_and_nonexistent_local_times_are_rejected(): void
    {
        $this->owner->tenant()->update(['timezone' => 'America/New_York']);
        $this->travelTo(CarbonImmutable::parse('2027-03-13T10:00:00-05:00'));
        $this->postJson('/api/v1/employee-shifts', $this->body(['expected_timezone' => 'America/New_York', 'starts_at' => '2027-03-14T02:30:00-05:00', 'ends_at' => '2027-03-14T04:00:00-04:00']))->assertUnprocessable();
        $this->travelTo(CarbonImmutable::parse('2027-11-06T10:00:00-04:00'));
        $this->postJson('/api/v1/employee-shifts', $this->body(['expected_timezone' => 'America/New_York', 'starts_at' => '2027-11-07T01:30:00-04:00', 'ends_at' => '2027-11-07T01:30:00-05:00']))->assertCreated();
        $this->postJson('/api/v1/employee-shifts', $this->body(['expected_timezone' => 'America/New_York', 'starts_at' => '2027-11-07T01:30:00-05:00', 'ends_at' => '2027-11-07T02:30:00-05:00']))->assertCreated();
    }
}
