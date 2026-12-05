<?php

namespace App\Http\Requests;

use App\Domains\Customers\Memberships;
use Illuminate\Foundation\Http\FormRequest;

final class MembershipProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        Memberships::authorize(true);

        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->isMethod('POST')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        return ['idempotency_key' => ['required', 'uuid'], 'tenant_id' => ['prohibited'], 'branch_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'integer', 'min:1'], 'revision' => [$this->isMethod('PUT') ? 'required' : 'prohibited', 'integer', 'min:1'], 'code' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'string', 'regex:/^[A-Z0-9_-]{1,30}$/D'], 'name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:300'], 'is_active' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:3', 'max:250']];
    }
}
