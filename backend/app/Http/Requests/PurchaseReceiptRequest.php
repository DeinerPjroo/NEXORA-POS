<?php

namespace App\Http\Requests;

use App\Domains\Operations\Money;
use Illuminate\Foundation\Http\FormRequest;

final class PurchaseReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        foreach (['purchases.view', 'purchases.receive', 'catalog.costs', 'inventory.view', 'inventory.manage'] as $key) {
            if (! $this->user()->can($key)) {
                return false;
            }
        }

        return true;
    }

    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'reference' => ['present', 'nullable', 'string', 'max:100'], 'reason' => ['required', 'string', 'min:3', 'max:250'], 'confirmed_received' => ['required', 'accepted'], 'accept_unassigned_stock' => ['required', 'boolean'], 'expected_timezone' => ['sometimes', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1', 'max:50'], 'items.*' => ['array:purchase_order_line_id,quantity,expected_remaining,stock_revision,expected_stock_quantity,lot'], 'items.*.purchase_order_line_id' => ['required', 'integer', 'min:1', 'distinct'], 'items.*.quantity' => ['required', ...Money::rules()], 'items.*.expected_remaining' => ['required', ...Money::rules()], 'items.*.stock_revision' => ['required', 'integer', 'min:0'], 'items.*.expected_stock_quantity' => ['required', ...Money::rules()], 'items.*.lot' => ['sometimes', 'nullable', 'array:code,expires_on,assign_verified'], 'items.*.lot.code' => ['required_with:items.*.lot', 'string', 'min:1', 'max:80'], 'items.*.lot.expires_on' => ['nullable', 'date_format:Y-m-d'], 'items.*.lot.assign_verified' => ['required_with:items.*.lot', 'boolean']];
    }
}
