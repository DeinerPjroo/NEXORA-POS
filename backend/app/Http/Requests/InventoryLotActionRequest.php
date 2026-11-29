<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class InventoryLotActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('inventory.view') && $this->user()->can('inventory.manage');
    }

    public function rules(): array
    {
        $decimal = ['string', 'regex:/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,4})?$/D'];

        return ['tenant_id' => ['prohibited'], 'branch_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:0'], 'expected_quantity' => ['required', ...$decimal], 'lot_revision' => ['required', 'integer', 'min:0'], 'expected_lot_quantity' => ['required', ...$decimal], 'quantity' => ['required', ...$decimal], 'confirmed_quantity' => ['required', 'accepted'], 'reason' => ['required', 'string', 'min:3', 'max:250'], 'purpose' => $this->routeIs('inventory.lot.withdraw') ? ['required', 'in:usage,discard'] : ['prohibited']];
    }
}
