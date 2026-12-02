<?php

namespace App\Http\Requests;

use App\Domains\Operations\Money;
use App\Domains\Purchasing\RecordSupplierCredit;
use Illuminate\Foundation\Http\FormRequest;

final class SupplierCreditRequest extends FormRequest
{
    public function authorize(): bool
    {
        RecordSupplierCredit::authorize();

        return true;
    }

    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'cash_session_id' => ['prohibited'], 'cash_movement_id' => ['prohibited'], 'supplier_payment_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'expected_due' => ['required', ...Money::rules()], 'currency' => ['required', 'string', 'size:3'], 'expected_timezone' => ['required', 'string', 'max:64'], 'amount' => ['required', ...Money::rules()], 'document_number' => ['required', 'string', 'max:100'], 'document_date' => ['required', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'min:3', 'max:250'], 'confirmed_credit' => ['required', 'accepted']];
    }
}
