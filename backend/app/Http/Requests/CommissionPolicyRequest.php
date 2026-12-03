<?php

namespace App\Http\Requests;

use App\Domains\Employees\SaveCommissionPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CommissionPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        SaveCommissionPolicy::authorize(true);

        return true;
    }

    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'effective_at' => ['prohibited'], 'created_at' => ['prohibited'], 'basis' => ['required', Rule::in(['product_net_ex_tax'])], 'idempotency_key' => ['required', 'uuid'], 'branch_id' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0'], 'currency' => ['required', 'string', 'size:3'], 'expected_timezone' => ['required', 'timezone'], 'is_enabled' => ['required', 'boolean'], 'percentage' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,2})?$/D'], 'attribution' => ['required', Rule::in(['order_creator', 'initial_waiter'])], 'reason' => ['required', 'string', 'min:3', 'max:250']];
    }
}
