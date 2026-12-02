<?php

namespace App\Http\Controllers;

use App\Domains\Employees\EmployeeRoster;
use App\Domains\Employees\RecordEmployeeAttendance;
use App\Http\Requests\EmployeeAttendanceRequest;
use App\Models\Branch;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeShift;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class EmployeeAttendanceController extends Controller
{
    public function context(Request $r)
    {
        RecordEmployeeAttendance::authorize();

        return ['branches' => Branch::orderBy('id')->get(['id', 'name', 'is_active']), 'timezone' => $r->user()->tenant()->firstOrFail()->timezone];
    }

    public function employees(Request $r, EmployeeRoster $roster)
    {
        RecordEmployeeAttendance::authorize(true);
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'search' => ['sometimes', 'nullable', 'string', 'max:80'], 'page' => ['sometimes', 'integer', 'min:1']]);

        return JsonResource::collection($roster->query($r->user(), (int) $d['branch_id'], $d['search'] ?? null)->orderBy('name')->orderBy('id')->paginate(20, ['id', 'name', 'employee_revision']));
    }

    public function shifts(Request $r)
    {
        RecordEmployeeAttendance::authorize(true);
        Gate::authorize('shifts.view');
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'employee_id' => ['required', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);
        $now = CarbonImmutable::now(config('app.timezone'));
        $shifts = EmployeeShift::where('branch_id', $d['branch_id'])->where('employee_id', $d['employee_id'])->where('ends_at', '>', $now)->whereDoesntHave('cancellation')->whereDoesntHave('attendance')->orderBy('starts_at')->limit(1001)->get();
        abort_if($shifts->count() > 1000, 422, 'Hay demasiados turnos del empleado para consultar sus opciones.');

        return ['data' => $shifts->filter(fn ($s) => $s->starts_at->setTimezone($s->timezone)->format('Y-m-d') <= $now->setTimezone($s->timezone)->format('Y-m-d') && $s->ends_at->setTimezone($s->timezone)->format('Y-m-d') >= $now->setTimezone($s->timezone)->format('Y-m-d'))->values()];
    }

    public function index(Request $r)
    {
        RecordEmployeeAttendance::authorize();
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d'], 'expected_timezone' => ['required', 'timezone'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);

        return DB::transaction(function () use ($r, $d) {
            $timezone = $r->user()->tenant()->firstOrFail()->timezone;
            abort_unless($timezone === $d['expected_timezone'], 409, 'La zona horaria cambio. Actualiza la consulta.');
            $from = CarbonImmutable::parse($d['from'], $timezone)->startOfDay();
            $to = CarbonImmutable::parse($d['to'], $timezone)->startOfDay()->addDay();
            abort_unless($to->greaterThan($from) && $to->lessThanOrEqualTo($from->addDays(31)), 422, 'Consulta hasta 31 dias por vez.');

            return JsonResource::collection(EmployeeAttendance::where('branch_id', $d['branch_id'])->where('started_at', '<', $to->setTimezone(config('app.timezone')))->where(fn ($q) => $q->where('started_at', '>=', $from->setTimezone(config('app.timezone')))->orWhere(fn ($open) => $open->whereDoesntHave('departure')->when($from->greaterThan(CarbonImmutable::now()), fn ($o) => $o->whereRaw('1 = 0')))->orWhereHas('departure', fn ($e) => $e->where('ended_at', '>', $from->setTimezone(config('app.timezone')))))->with('departure')->latest('started_at')->orderByDesc('id')->paginate(20));
        });
    }

    public function store(EmployeeAttendanceRequest $r, RecordEmployeeAttendance $service)
    {
        return response()->json(['data' => $service->enter($r->user(), $r->validated())], 201);
    }

    public function leave(EmployeeAttendanceRequest $r, EmployeeAttendance $employeeAttendance, RecordEmployeeAttendance $service)
    {
        return ['data' => $service->leave($r->user(), $employeeAttendance, $r->validated())];
    }
}
