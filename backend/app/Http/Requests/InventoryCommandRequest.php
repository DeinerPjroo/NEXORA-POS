<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class InventoryCommandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('inventory.view') && $this->user()->can('inventory.manage');
    }

    public function rules(): array
    {
        $base = ['tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid']];
        if (! $this->route('inventoryItem')) {
            return [...$base, 'name' => ['required', 'string', 'max:120'], 'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/D'], 'unit' => ['required', 'in:unit,kg,l']];
        }
        $decimal = ['string', 'regex:/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,4})?$/D'];

        return [...$base, 'branch_id' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0'], 'expected_quantity' => ['required', ...$decimal], 'quantity' => ['required', ...$decimal], 'direction' => ['required', 'in:in,out'], 'reason' => ['required', 'string', 'min:3', 'max:250']];
    }
}
