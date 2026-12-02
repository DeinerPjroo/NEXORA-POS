<?php

namespace App\Domains\Employees;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeShift;
use App\Models\EmployeeShiftCancellation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class PlanEmployeeShift
{
    public static function authorize(bool $manage = false): void
    {
        Gate::authorize('team.view');
        Gate::authorize('shifts.view');
        if ($manage) {
            Gate::authorize('shifts.manage');
        }
    }

    private function instant(string $value, string $timezone): CarbonImmutable
    {
        $instant = CarbonImmutable::createFromFormat('!Y-m-d\\TH:i:sP', $value);
        abort_unless($instant->setTimezone($timezone)->format('Y-m-d\\TH:i:sP') === $value, 422, 'El horario y desplazamiento no corresponden a la zona de la empresa.');

        return $instant->setTimezone(config('app.timezone'));
    }

    public function create(User $actor, array $data): EmployeeShift
    {
        self::authorize(true);
        Branch::findOrFail($data['branch_id']);
        User::where('tenant_id', $actor->tenant_id)->findOrFail($data['employee_id']);

        return app(IdempotentOperation::class)->run($actor, 'employee.shift.create', $data, EmployeeShift::class, function ($data) use ($actor) {
            $branch = Branch::findOrFail($data['branch_id']);
            $employee = User::where('tenant_id', $actor->tenant_id)->lockForUpdate()->findOrFail($data['employee_id']);
            abort_unless($branch->is_active && $employee->is_active && ! $employee->role->is_owner && $employee->canAccessBranch($branch->id), 409, 'Selecciona un empleado activo autorizado para esta sucursal.');
            abort_unless($employee->employee_revision === (int) $data['employee_revision'], 409, 'Los accesos del empleado cambiaron. Actualiza su seleccion.');
            $timezone = $actor->tenant()->firstOrFail()->timezone;
            abort_unless($timezone === $data['expected_timezone'], 409, 'La zona horaria cambio. Actualiza el formulario.');
            $start = $this->instant($data['starts_at'], $timezone);
            $end = $this->instant($data['ends_at'], $timezone);
            abort_unless($start->greaterThan(now()) && $start->lessThanOrEqualTo(now()->addDays(366)) && $end->greaterThan($start) && $end->lessThanOrEqualTo($start->addHours(24)), 422, 'Programa un turno futuro de hasta 24 horas, dentro de los proximos 366 dias.');
            // El cruce se comprueba en toda la empresa, sin exponer sucursales ajenas.
            $overlap = DB::table('employee_shifts as s')->where('s.tenant_id', $actor->tenant_id)->where('s.employee_id', $employee->id)->where('s.starts_at', '<', $end)->where('s.ends_at', '>', $start)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('employee_shift_cancellations as c')->whereColumn('c.tenant_id', 's.tenant_id')->whereColumn('c.employee_shift_id', 's.id'))->exists();
            abort_if($overlap, 409, 'El empleado ya tiene un turno que cruza ese horario.');
            $shift = EmployeeShift::create(['branch_id' => $branch->id, 'employee_id' => $employee->id, 'actor_id' => $actor->id, 'employee_revision' => $employee->employee_revision, 'revision' => 1, 'employee_name' => $employee->name, 'timezone' => $timezone, 'starts_at' => $start, 'ends_at' => $end, 'reason' => $data['reason'], 'created_at' => now()]);
            Audit::record('employee.shift.planned', 'Se programo un turno sin registrar asistencia ni pagos.', $actor, ['employee_shift_id' => $shift->id, 'employee_id' => $employee->id, 'reason' => $data['reason']]);

            return $shift;
        });
    }

    public function cancel(User $actor, EmployeeShift $shift, array $data): EmployeeShiftCancellation
    {
        self::authorize(true);
        EmployeeShift::findOrFail($shift->id);

        return app(IdempotentOperation::class)->run($actor, 'employee.shift.cancel.'.$shift->id, $data, EmployeeShiftCancellation::class, function ($data) use ($actor, $shift) {
            $shift = EmployeeShift::whereKey($shift->id)->lockForUpdate()->firstOrFail();
            abort_unless($shift->revision === (int) $data['revision'] && ! $shift->cancellation()->exists(), 409, 'El turno ya cambio. Actualiza la consulta.');
            abort_if(EmployeeAttendance::where('employee_shift_id', $shift->id)->exists(), 409, 'El turno tiene asistencia registrada y no puede cancelarse.');
            abort_unless($shift->starts_at->greaterThan(now()), 409, 'Solo se pueden cancelar turnos que aun no comenzaron.');
            $event = EmployeeShiftCancellation::create(['branch_id' => $shift->branch_id, 'employee_shift_id' => $shift->id, 'actor_id' => $actor->id, 'revision' => 2, 'reason' => $data['reason'], 'created_at' => now()]);
            Audit::record('employee.shift.cancelled', 'Se cancelo un turno programado conservando su historia.', $actor, ['employee_shift_id' => $shift->id, 'reason' => $data['reason']]);

            return $event;
        });
    }
}
