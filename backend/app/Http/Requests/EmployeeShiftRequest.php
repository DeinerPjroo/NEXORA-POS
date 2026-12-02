<?php

namespace App\Http\Requests;

use App\Domains\Employees\PlanEmployeeShift;
use Illuminate\Foundation\Http\FormRequest;

final class EmployeeShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        PlanEmployeeShift::authorize(true);

        return true;
    }

    public function rules(): array
    {
        $base = ['tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'min:3', 'max:250']];
        if ($this->route('employeeShift')) {
            return [...$base, 'revision' => ['required', 'integer', 'min:1']];
        }

        return [...$base, 'branch_id' => ['required', 'integer', 'min:1'], 'employee_id' => ['required', 'integer', 'min:1'], 'employee_revision' => ['required', 'integer', 'min:1'], 'expected_timezone' => ['required', 'timezone'], 'starts_at' => ['required', 'date_format:Y-m-d\\TH:i:sP'], 'ends_at' => ['required', 'date_format:Y-m-d\\TH:i:sP']];
    }
}
