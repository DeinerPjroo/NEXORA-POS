<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PaymentInstrumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('payments.instruments.view') && $this->user()->hasPermission('payments.instruments.manage');
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'], 'tenant_id' => ['prohibited'], 'name' => ['required', 'string', 'max:80'], 'currency' => ['required', Rule::in(['COP', 'USD', 'EUR'])], 'is_active' => ['required', 'boolean'],
            'branch_ids' => ['present', 'nullable', 'array', 'min:1', 'max:100'], 'branch_ids.*' => ['integer', 'distinct', 'min:1'],
            'settlement_receiver_id' => ['nullable', 'integer', 'min:1'],
            'details' => ['required', 'array:institution,holder,identifier,account_type,instructions,provider,device_identifier'],
            'details.institution' => ['sometimes', 'string', 'max:80'], 'details.holder' => ['sometimes', 'string', 'max:120'], 'details.identifier' => ['sometimes', 'string', 'max:80'],
            'details.account_type' => ['sometimes', Rule::in(['savings', 'current', 'wallet', 'other'])], 'details.instructions' => ['sometimes', 'nullable', 'string', 'max:500'], 'details.provider' => ['sometimes', 'string', 'max:80'], 'details.device_identifier' => ['sometimes', 'string', 'max:80'],
        ] + ($this->isMethod('POST') ? ['kind' => ['required', Rule::in(['receiver', 'card_terminal'])], 'code' => ['required', 'string', 'max:24', 'regex:/^[a-zA-Z0-9_-]+$/D']] : ['kind' => ['prohibited'], 'code' => ['prohibited'], 'revision' => ['required', 'integer', 'min:1']]);
    }
}
