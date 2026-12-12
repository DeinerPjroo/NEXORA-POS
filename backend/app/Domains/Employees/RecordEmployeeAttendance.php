<?php

namespace App\Domains\Employees;

use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeAttendanceExit;
use App\Models\EmployeeAttendanceOpen;
use App\Models\EmployeeShift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class RecordEmployeeAttendance
{
    public static function authorize(bool $manage = false): void
    {
        Gate::authorize('team.view');
        Gate::authorize('attendance.view');
        if ($manage) {
            Gate::authorize('attendance.manage');
        }
    }

    public function enter(User $actor, array $data): EmployeeAttendance
    {
        self::authorize(true);
        Branch::findOrFail($data['branch_id']);
        User::where('tenant_id', $actor->tenant_id)->findOrFail($data['employee_id']);
        if (isset($data['employee_shift_id'])) {
            Gate::authorize('shifts.view');
        }

        return app(IdempotentOperation::class)->run($actor, 'employee.attendance.enter', $data, EmployeeAttendance::class, function ($data) use ($actor) {
            $branch = Branch::findOrFail($data['branch_id']);
            $employee = User::where('tenant_id', $actor->tenant_id)->lockForUpdate()->findOrFail($data['employee_id']);
            abort_unless($branch->is_active && $employee->is_active && ! $employee->role->is_owner && $employee->canAccessBranch($branch->id), 409, 'Selecciona un empleado activo autorizado en la sucursal.');
            abort_unless($employee->employee_revision === (int) $data['employee_revision'], 409, 'Los accesos del empleado cambiaron. Actualiza su seleccion.');
            $timezone = $actor->tenant()->firstOrFail()->timezone;
            abort_unless($timezone === $data['expected_timezone'], 409, 'La zona horaria cambio. Actualiza el formulario.');
            abort_unless(filter_var($data['confirmed_present'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma la presencia real del empleado.');
            abort_if(DB::table('employee_attendance_opens')->where('tenant_id', $actor->tenant_id)->where('employee_id', $employee->id)->exists(), 409, 'El empleado ya tiene una entrada abierta. Registra su salida antes de otra entrada.');
            $now = CarbonImmutable::now(config('app.timezone'))->startOfSecond();
            $shift = null;
            if (isset($data['employee_shift_id'])) {
                $shift = EmployeeShift::where('branch_id', $branch->id)->where('employee_id', $employee->id)->lockForUpdate()->findOrFail($data['employee_shift_id']);
                $day = $now->setTimezone($shift->timezone)->format('Y-m-d');
                abort_unless($shift->revision === (int) $data['shift_revision'] && ! $shift->cancellation()->exists() && ! EmployeeAttendance::where('employee_shift_id', $shift->id)->exists() && $day >= $shift->starts_at->setTimezone($shift->timezone)->format('Y-m-d') && $day <= $shift->ends_at->setTimezone($shift->timezone)->format('Y-m-d') && $now->lessThan($shift->ends_at), 409, 'El turno no esta disponible para esta entrada. Puedes registrar una entrada sin turno con motivo.');
            }
            if ($shift === null) {
                CloudEntitlements::assertModuleChange($actor->tenant_id, 'attendance');
            }
            $entry = EmployeeAttendance::create(['branch_id' => $branch->id, 'employee_id' => $employee->id, 'actor_id' => $actor->id, 'employee_shift_id' => $shift?->id, 'employee_revision' => $employee->employee_revision, 'revision' => 1, 'employee_name' => $employee->name, 'timezone' => $timezone, 'started_at' => $now, 'reason' => $data['reason'], 'confirmed_present' => true, 'created_at' => $now]);
            EmployeeAttendanceOpen::create(['branch_id' => $branch->id, 'employee_id' => $employee->id, 'employee_attendance_id' => $entry->id]);
            Audit::record('employee.attendance.entered', 'Se confirmo presencia con hora del servidor, sin generar pago.', $actor, ['employee_attendance_id' => $entry->id, 'employee_id' => $employee->id, 'reason' => $data['reason']]);

            return $entry;
        });
    }

    public function leave(User $actor, EmployeeAttendance $entry, array $data): EmployeeAttendanceExit
    {
        self::authorize(true);
        EmployeeAttendance::findOrFail($entry->id);

        return app(IdempotentOperation::class)->run($actor, 'employee.attendance.leave.'.$entry->id, $data, EmployeeAttendanceExit::class, function ($data) use ($actor, $entry) {
            $entry = EmployeeAttendance::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            abort_unless($entry->revision === (int) $data['revision'] && ! $entry->departure()->exists(), 409, 'La asistencia ya tiene salida o cambio. Actualiza su consulta.');
            abort_unless(filter_var($data['confirmed_departure'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma la salida real del empleado.');
            $open = EmployeeAttendanceOpen::where('employee_attendance_id', $entry->id)->lockForUpdate()->firstOrFail();
            $now = CarbonImmutable::now(config('app.timezone'))->startOfSecond();
            abort_unless($now->greaterThanOrEqualTo($entry->started_at), 409, 'La hora del servidor es anterior a la entrada.');
            $seconds = $now->getTimestamp() - $entry->started_at->getTimestamp();
            $exit = EmployeeAttendanceExit::create(['branch_id' => $entry->branch_id, 'employee_id' => $entry->employee_id, 'employee_attendance_id' => $entry->id, 'actor_id' => $actor->id, 'revision' => 2, 'ended_at' => $now, 'elapsed_seconds' => $seconds, 'reason' => $data['reason'], 'confirmed_departure' => true, 'created_at' => $now]);
            $open->delete();
            Audit::record('employee.attendance.left', 'Se confirmo salida conservando entrada original; tiempo entre marcas no es nomina.', $actor, ['employee_attendance_id' => $entry->id, 'employee_attendance_exit_id' => $exit->id, 'reason' => $data['reason']]);

            return $exit;
        });
    }
}
