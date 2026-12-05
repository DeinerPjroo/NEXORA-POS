<?php

namespace App\Http\Requests;

use App\Domains\Customers\SaveLoyaltyPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class LoyaltyPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        SaveLoyaltyPolicy::authorize(true);

        return true;
    }

    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'], 'effective_at' => ['prohibited'], 'created_at' => ['prohibited'],
            'idempotency_key' => ['required', 'uuid'], 'branch_id' => ['required', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:0'], 'currency' => ['required', 'string', 'size:3'],
            'expected_timezone' => ['required', 'timezone'], 'is_enabled' => ['required', 'boolean'],
            'step_amount' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/D'],
            'points_per_step' => ['required', 'integer', 'min:1', 'max:1000000'],
            'basis' => ['required', Rule::in(['product_net_ex_tax'])],
            'rounding' => ['required', Rule::in(['floor_steps'])],
            'redemption_enabled' => ['sometimes', 'boolean'],
            'redemption_points' => ['required_if:redemption_enabled,true', 'nullable', 'string', 'regex:/^[1-9][0-9]{0,29}$/D'],
            'redemption_amount' => ['required_if:redemption_enabled,true', 'nullable', 'string', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/D'],
            'redemption_mode' => ['sometimes', Rule::in(['fixed_discount'])],
            'reason' => ['required', 'string', 'min:3', 'max:250'],
        ];
    }
}
