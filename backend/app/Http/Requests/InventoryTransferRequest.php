<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class InventoryTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('inventory.view') && $this->user()->can('inventory.manage');
    }

    public function rules(): array
    {
        $decimal = ['string', 'regex:/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,4})?$/D'];

        return ['tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'from_branch_id' => ['required', 'integer', 'min:1'], 'to_branch_id' => ['required', 'integer', 'min:1', 'different:from_branch_id'], 'from_revision' => ['required', 'integer', 'min:0'], 'to_revision' => ['required', 'integer', 'min:0'], 'from_quantity' => ['required', ...$decimal], 'to_quantity' => ['required', ...$decimal], 'quantity' => ['required', ...$decimal], 'reason' => ['required', 'string', 'min:3', 'max:250'], 'confirmed_handover' => ['required', 'accepted']];
    }
}
