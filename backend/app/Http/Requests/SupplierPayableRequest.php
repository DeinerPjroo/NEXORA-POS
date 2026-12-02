<?php

namespace App\Http\Requests;

use App\Domains\Operations\Money;
use Illuminate\Foundation\Http\FormRequest;

final class SupplierPayableRequest extends FormRequest
{
    public function authorize(): bool
    {
        foreach (['purchases.view', 'catalog.costs', 'payables.view', 'payables.manage'] as $key) {
            if (! $this->user()->can($key)) {
                return false;
            }
        }

        return true;
    }

    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'currency' => ['required', 'string', 'size:3'], 'expected_timezone' => ['required', 'string', 'max:64'], 'document_number' => ['required', 'string', 'max:100'], 'document_date' => ['required', 'date_format:Y-m-d'], 'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:document_date'], 'amount' => ['required', ...Money::rules()], 'confirmed_document' => ['required', 'accepted'], 'reason' => ['required', 'string', 'min:3', 'max:250']];
    }
}
