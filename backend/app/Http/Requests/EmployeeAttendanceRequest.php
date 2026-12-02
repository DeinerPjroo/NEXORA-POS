<?php

namespace App\Http\Requests;

use App\Domains\Employees\RecordEmployeeAttendance;
use Illuminate\Foundation\Http\FormRequest;

final class EmployeeAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        RecordEmployeeAttendance::authorize(true);

        return true;
    }

    public function rules(): array
    {
        $base = ['tenant_id' => ['prohibited'], 'started_at' => ['prohibited'], 'ended_at' => ['prohibited'], 'elapsed_seconds' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'min:3', 'max:250']];
        if ($this->route('employeeAttendance')) {
            return [...$base, 'revision' => ['required', 'integer', 'min:1'], 'confirmed_departure' => ['required', 'accepted']];
        }

        return [...$base, 'branch_id' => ['required', 'integer', 'min:1'], 'employee_id' => ['required', 'integer', 'min:1'], 'employee_revision' => ['required', 'integer', 'min:1'], 'employee_shift_id' => ['sometimes', 'nullable', 'integer', 'min:1'], 'shift_revision' => ['required_with:employee_shift_id', 'integer', 'min:1'], 'expected_timezone' => ['required', 'timezone'], 'confirmed_present' => ['required', 'accepted']];
    }
}
