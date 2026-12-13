<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('sales.configure');
    }

    protected function prepareForValidation(): void
    {
        if ($this->isMethod('POST') && is_string($this->input('code'))) {
            $this->merge(['code' => strtolower(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:60'], 'is_active' => ['required', 'boolean'],
            'tenant_id' => ['prohibited'], 'is_system' => ['prohibited'],
            'configuration' => ['sometimes', 'array:schema_version,icon,color,sort_order,branch_ids,channels,allow_partial,allow_mixed,require_reference,usage_permission,instrument_requirement,instrument_kind,evidence_requirement,evidence_upload,evidence_qr,evidence_device,verification_requirement,verification_separate_approver'],
            'configuration.verification_requirement' => ['sometimes', Rule::in(['off', 'optional', 'required'])],
            'configuration.verification_separate_approver' => ['sometimes', 'boolean'],
            'configuration.schema_version' => ['required_with:configuration', Rule::in([1])],
            'configuration.icon' => ['required_with:configuration', Rule::in(['banknote', 'landmark', 'credit-card', 'wallet'])],
            'configuration.color' => ['required_with:configuration', Rule::in(['ocean', 'emerald', 'amber', 'violet', 'slate'])],
            'configuration.sort_order' => ['required_with:configuration', 'integer', 'min:0', 'max:999'],
            'configuration.branch_ids' => ['present_with:configuration', 'nullable', 'array', 'min:1', 'max:100'],
            'configuration.branch_ids.*' => ['integer', 'distinct', 'min:1'],
            'configuration.channels' => ['required_with:configuration', 'array', 'min:1', 'max:3'],
            'configuration.channels.*' => ['distinct', Rule::in(['dine_in', 'takeaway', 'delivery'])],
            'configuration.allow_partial' => ['required_with:configuration', 'boolean'],
            'configuration.allow_mixed' => ['required_with:configuration', 'boolean'],
            'configuration.require_reference' => ['required_with:configuration', 'boolean'],
            'configuration.evidence_requirement' => ['sometimes', Rule::in(['off', 'optional', 'required'])], 'configuration.evidence_upload' => ['sometimes', 'boolean'], 'configuration.evidence_qr' => ['sometimes', 'boolean'], 'configuration.evidence_device' => ['sometimes', 'boolean'],
            'configuration.instrument_requirement' => ['sometimes', Rule::in(['off', 'optional', 'required'])],
            'configuration.instrument_kind' => ['sometimes', 'nullable', Rule::in(['receiver', 'card_terminal'])],
            'configuration.usage_permission' => ['present_with:configuration', 'nullable', Rule::in(['sales.collect', 'cash.manage', 'sales.reconcile'])],
        ] + ($this->isMethod('POST') ? [
            'idempotency_key' => ['required', 'uuid'], 'code' => ['required', 'string', 'min:2', 'max:20', 'regex:/^[a-z0-9_-]+$/D'],
            'kind' => ['required', Rule::in(['cash', 'non_cash'])],
        ] : ['idempotency_key' => ['sometimes', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'code' => ['prohibited'], 'kind' => ['prohibited']]);
    }
}
