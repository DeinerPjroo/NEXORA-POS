<?php

namespace App\Http\Requests;

use App\Domains\Customers\Memberships;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CustomerMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        Memberships::authorize(true);

        return true;
    }

    public function rules(): array
    {
        return ['idempotency_key' => ['required', 'uuid'], 'tenant_id' => ['prohibited'], 'branch_id' => ['prohibited'], 'customer_id' => ['prohibited'], 'program_snapshot' => ['prohibited'], 'revision' => ['required', 'integer', 'min:1'], 'expected_timezone' => ['required', 'timezone'], 'action' => ['required', Rule::in(['enroll', 'cancel'])], 'membership_program_id' => ['required_if:action,enroll', 'prohibited_if:action,cancel', 'integer', 'min:1'], 'program_revision' => ['required_if:action,enroll', 'prohibited_if:action,cancel', 'integer', 'min:1'], 'valid_until' => ['nullable', 'prohibited_if:action,cancel', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'min:3', 'max:250']];
    }
}
