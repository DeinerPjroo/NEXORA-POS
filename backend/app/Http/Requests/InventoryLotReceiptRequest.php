<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class InventoryLotReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('inventory.view') && $this->user()->can('inventory.manage');
    }

    public function rules(): array
    {
        $decimal = ['string', 'regex:/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,4})?$/D'];

        return ['tenant_id' => ['prohibited'], 'inventory_movement_id' => ['prohibited'], 'direction' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'branch_id' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0'], 'expected_quantity' => ['required', ...$decimal], 'quantity' => ['required', ...$decimal], 'lot_code' => ['required', 'string', 'max:80'], 'expires_on' => ['present', 'nullable', 'date_format:Y-m-d'], 'expected_timezone' => ['required', 'timezone', 'max:64'], 'confirmed_received' => ['required', 'accepted'], 'reason' => ['required', 'string', 'min:3', 'max:250']];
    }
}
