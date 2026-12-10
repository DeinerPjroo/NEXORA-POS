<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DiningSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('dining.operate');
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return ['idempotency_key' => ['required', 'uuid'], 'revision' => [$create ? 'prohibited' : 'required', 'integer', 'min:1'],
            'branch_id' => [$create ? 'required' : 'prohibited', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $this->user()->tenant_id)],
            'tables' => ['required', 'array', 'list', 'min:1', 'max:20'], 'tables.*' => ['required', 'array:id,revision'], 'tables.*.id' => ['required', 'integer', 'min:1', 'distinct:strict'], 'tables.*.revision' => ['required', 'integer', 'min:1'],
            'guest_count' => ['sometimes', 'nullable', 'integer', 'between:1,100'], 'waiter_id' => ['present', 'nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $this->user()->tenant_id)],
            'notes' => ['nullable', 'string', 'max:300'], 'tenant_id' => ['prohibited']];
    }
}
