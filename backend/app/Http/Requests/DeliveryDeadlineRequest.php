<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class DeliveryDeadlineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('deliveries.configure');
    }

    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'branch_id' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0'], 'minutes' => ['present', 'nullable', 'integer', 'between:1,1440'], 'reason' => ['required', 'string', 'min:3', 'max:250'], 'idempotency_key' => ['required', 'uuid']];
    }
}
