<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class InventoryLotTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('inventory.view') && $this->user()->can('inventory.manage');
    }

    public function rules(): array
    {
        $decimal = ['string', 'regex:/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,4})?$/D'];

        return ['tenant_id' => ['prohibited'], 'from_branch_id' => ['prohibited'], 'lot_code' => ['prohibited'], 'expires_on' => ['prohibited'], 'timezone' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:0'], 'expected_quantity' => ['required', ...$decimal], 'lot_revision' => ['required', 'integer', 'min:1'], 'expected_lot_quantity' => ['required', ...$decimal], 'to_branch_id' => ['required', 'integer', 'min:1'], 'to_revision' => ['required', 'integer', 'min:0'], 'to_quantity' => ['required', ...$decimal], 'quantity' => ['required', ...$decimal], 'reason' => ['required', 'string', 'min:3', 'max:250'], 'confirmed_handover' => ['required', 'accepted']];
    }
}
