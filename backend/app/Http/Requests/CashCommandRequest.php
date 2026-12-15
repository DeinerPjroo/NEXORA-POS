<?php

namespace App\Http\Requests;

use App\Domains\Operations\Money;
use App\Domains\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CashCommandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission($this->routeIs('cash.movements.store') ? 'cash.movements' : 'cash.manage');
    }

    protected function prepareForValidation(): void
    {
        if ($this->routeIs('cash.registers.store')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        $common = ['idempotency_key' => ['required', 'uuid'], 'tenant_id' => ['prohibited']];

        return $common + match (true) {
            $this->routeIs('cash.registers.store') => [
                'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('tenant_id', app(TenantContext::class)->id())],
                'name' => ['required', 'string', 'max:80'], 'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/D'],
            ],
            $this->routeIs('cash.sessions.open') => [
                'opening_amount' => ['required', ...Money::rules()], 'currency' => ['required', Rule::in(['COP', 'USD', 'EUR'])],
                'completion_order_id' => ['sometimes', 'prohibits:completion_payable_id,completion_custody_id,completion_payment_id', 'integer', 'min:1'],
                'completion_payable_id' => ['sometimes', 'prohibits:completion_order_id,completion_custody_id,completion_payment_id', 'integer', 'min:1'],
                'completion_custody_id' => ['sometimes', 'prohibits:completion_order_id,completion_payable_id,completion_payment_id', 'integer', 'min:1'],
                'completion_payment_id' => ['sometimes', 'prohibits:completion_order_id,completion_payable_id,completion_custody_id', 'integer', 'min:1'],
                'completion_payment_revision' => ['required_with:completion_payment_id', 'integer', 'min:1'],
                'completion_expected_recoverable' => ['required_with:completion_payment_id', ...Money::rules()],
                'completion_custody_kind' => ['required_with:completion_custody_id', 'in:courier_return,courier_settle'],
                'completion_custody_revision' => ['required_with:completion_custody_id', 'integer', 'min:0'],
                'completion_expected_pending' => ['required_with:completion_custody_id', ...Money::rules()],
                'completion_payable_revision' => ['required_with:completion_payable_id', 'integer', 'min:1'],
                'completion_expected_due' => ['required_with:completion_payable_id', ...Money::rules()],
                'completion_order_revision' => ['required_with:completion_order_id', 'integer', 'min:1'],
                'completion_sale_revision' => ['sometimes', 'integer', 'min:1'],
                'completion_mode' => ['required_with:completion_order_id,completion_payable_id,completion_custody_id,completion_payment_id', Rule::in($this->has('completion_payment_id') ? ['supplier_recover'] : ($this->has('completion_custody_id') ? ['courier_return', 'courier_settle'] : ($this->has('completion_payable_id') ? ['supplier_pay'] : ['settle', 'refund'])))],
                'completion_reason' => ['required_with:completion_order_id,completion_payable_id,completion_custody_id,completion_payment_id', 'string', 'min:3', 'max:300'],
                'completion_confirmed' => ($this->has('completion_order_id') || $this->has('completion_payable_id') || $this->has('completion_custody_id') || $this->has('completion_payment_id')) ? ['required', 'accepted'] : ['prohibited'],
            ],
            $this->routeIs('cash.movements.store') => [
                'revision' => ['required', 'integer', 'min:1'], 'type' => ['required', Rule::in(['income', 'expense'])],
                'amount' => ['required', ...Money::rules()], 'reason' => ['required', 'string', 'min:3', 'max:300'],
            ],
            default => [
                'revision' => ['required', 'integer', 'min:1'], 'counted_amount' => ['required', ...Money::rules()],
                'closing_note' => ['nullable', 'string', 'max:500'],
            ],
        };
    }
}
