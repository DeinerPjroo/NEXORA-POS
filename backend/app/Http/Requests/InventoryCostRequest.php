<?php

namespace App\Http\Requests;

use App\Domains\Operations\Money;
use Illuminate\Foundation\Http\FormRequest;

final class InventoryCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('recipes.view') && $this->user()->can('recipes.manage') && $this->user()->can('catalog.costs');
    }

    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'branch_id' => ['required', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:0'], 'unit_cost' => ['present', 'nullable', ...Money::rules()],
            'currency' => ['required', 'in:COP,USD,EUR'], 'expected_timezone' => ['required', 'string', 'max:64'],
            'effective_on' => ['required', 'date_format:Y-m-d'], 'source' => ['required', 'string', 'min:3', 'max:160'],
            'reason' => ['required', 'string', 'min:3', 'max:250'],
        ];
    }
}
