<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('suppliers.view') && $this->user()->can('suppliers.manage');
    }

    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:0'],
            'code' => ['required', 'string', 'max:40', 'regex:/\A[A-Z0-9][A-Z0-9_-]*\z/'], 'name' => ['required', 'string', 'max:160'],
            'tax_id' => ['present', 'nullable', 'string', 'max:40'], 'contact_name' => ['present', 'nullable', 'string', 'max:120'],
            'email' => ['present', 'nullable', 'email:rfc', 'max:254'], 'phone' => ['present', 'nullable', 'string', 'max:40'],
            'address' => ['present', 'nullable', 'string', 'max:300'], 'notes' => ['present', 'nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:3', 'max:250'],
        ];
    }
}
