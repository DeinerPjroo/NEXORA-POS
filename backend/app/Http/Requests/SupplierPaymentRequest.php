<?php

namespace App\Http\Requests;

use App\Domains\Operations\Money;
use App\Domains\Purchasing\RecordSupplierPayment;
use Illuminate\Foundation\Http\FormRequest;

final class SupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        RecordSupplierPayment::authorizePay();

        return true;
    }

    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'expected_due' => ['required', ...Money::rules()], 'currency' => ['required', 'string', 'size:3'], 'amount' => ['required', ...Money::rules()], 'payment_method_id' => ['required', 'integer', 'min:1'], 'method_revision' => ['required', 'integer', 'min:1'], 'cash_session_id' => ['sometimes', 'integer', 'min:1'], 'cash_revision' => ['sometimes', 'integer', 'min:1'], 'reference' => ['present', 'nullable', 'string', 'max:120'], 'reason' => ['required', 'string', 'min:3', 'max:250'], 'confirmed_payment' => ['required', 'accepted']];
    }
}
