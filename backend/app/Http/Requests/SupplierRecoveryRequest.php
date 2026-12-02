<?php

namespace App\Http\Requests;

use App\Domains\Operations\Money;
use App\Domains\Purchasing\RecoverSupplierPayment;
use Illuminate\Foundation\Http\FormRequest;

final class SupplierRecoveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        RecoverSupplierPayment::authorize();

        return true;
    }

    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'expected_due' => ['required', ...Money::rules()], 'expected_recoverable' => ['required', ...Money::rules()], 'currency' => ['required', 'string', 'size:3'], 'amount' => ['required', ...Money::rules()], 'cash_session_id' => ['sometimes', 'integer', 'min:1'], 'cash_revision' => ['sometimes', 'integer', 'min:1'], 'reference' => ['present', 'nullable', 'string', 'max:120'], 'reason' => ['required', 'string', 'min:3', 'max:250'], 'confirmed_received' => ['required', 'accepted']];
    }
}
