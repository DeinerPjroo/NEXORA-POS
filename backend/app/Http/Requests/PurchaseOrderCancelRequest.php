<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PurchaseOrderCancelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('purchases.view') && $this->user()->can('purchases.cancel') && $this->user()->can('catalog.costs');
    }

    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'min:3', 'max:250']];
    }
}
