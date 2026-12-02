<?php

namespace App\Http\Requests;

use App\Domains\Operations\Money;
use Illuminate\Foundation\Http\FormRequest;

final class PurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        foreach (['purchases.view', 'purchases.manage', 'catalog.costs', 'inventory.view', 'suppliers.view'] as $key) {
            if (! $this->user()->can($key)) {
                return false;
            }
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'], 'idempotency_key' => $this->routeIs('purchase.preview') ? ['prohibited'] : ['required', 'uuid'],
            'branch_id' => ['required', 'integer', 'min:1'], 'supplier_id' => ['required', 'integer', 'min:1'], 'supplier_revision' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'in:COP,USD,EUR'], 'reference' => ['present', 'nullable', 'string', 'max:100'], 'notes' => ['present', 'nullable', 'string', 'max:1000'], 'reason' => ['required', 'string', 'min:3', 'max:250'],
            'expected_base_total' => $this->routeIs('purchase.preview') ? ['prohibited'] : ['required', ...Money::rules()],
            'items' => ['required', 'array', 'min:1', 'max:50'], 'items.*' => ['array:inventory_item_id,quantity,unit_cost'],
            'items.*.inventory_item_id' => ['required', 'integer', 'min:1', 'distinct'], 'items.*.quantity' => ['required', ...Money::rules()], 'items.*.unit_cost' => ['required', ...Money::rules()],
        ];
    }
}
