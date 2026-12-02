<?php

namespace App\Http\Controllers;

use App\Domains\Employees\EmployeeRoster;
use App\Domains\Employees\PlanEmployeeShift;
use App\Http\Requests\EmployeeShiftRequest;
use App\Models\Branch;
use App\Models\EmployeeShift;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

final class EmployeeShiftController extends Controller
{
    public function context(Request $r)
    {
        PlanEmployeeShift::authorize();

        return ['branches' => Branch::orderBy('id')->get(['id', 'name', 'is_active']), 'timezone' => $r->user()->tenant()->firstOrFail()->timezone];
    }

    public function employees(Request $r)
    {
        PlanEmployeeShift::authorize(true);
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'search' => ['sometimes', 'nullable', 'string', 'max:80'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $query = app(EmployeeRoster::class)->query($r->user(), (int) $d['branch_id'], $d['search'] ?? null);

        return JsonResource::collection($query->orderBy('name')->orderBy('id')->paginate(20, ['id', 'name', 'employee_revision']));
    }

    public function index(Request $r)
    {
        PlanEmployeeShift::authorize();
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d'], 'expected_timezone' => ['required', 'timezone'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);

        return DB::transaction(function () use ($r, $d) {
            $timezone = $r->user()->tenant()->firstOrFail()->timezone;
            abort_unless($timezone === $d['expected_timezone'], 409, 'La zona horaria cambio. Actualiza la consulta.');
            $from = CarbonImmutable::parse($d['from'], $timezone)->startOfDay();
            $to = CarbonImmutable::parse($d['to'], $timezone)->startOfDay()->addDay();
            abort_unless($to->greaterThan($from) && $to->lessThanOrEqualTo($from->addDays(31)), 422, 'Consulta hasta 31 dias por vez.');

            return JsonResource::collection(EmployeeShift::where('branch_id', $d['branch_id'])->where('starts_at', '<', $to->setTimezone(config('app.timezone')))->where('ends_at', '>', $from->setTimezone(config('app.timezone')))->with('cancellation')->orderBy('starts_at')->orderBy('id')->paginate(20));
        });
    }

    public function store(EmployeeShiftRequest $r, PlanEmployeeShift $service)
    {
        return response()->json(['data' => $service->create($r->user(), $r->validated())], 201);
    }

    public function cancel(EmployeeShiftRequest $r, EmployeeShift $employeeShift, PlanEmployeeShift $service)
    {
        return ['data' => $service->cancel($r->user(), $employeeShift, $r->validated())];
    }
}
