<?php

namespace App\Http\Requests;

use App\Domains\Sales\SaleTotals;
use Illuminate\Foundation\Http\FormRequest;

final class PaymentReviewBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('sales.view') && $this->user()->hasPermission('sales.reconcile');
    }

    public function rules(): array
    {
        return ['idempotency_key' => ['required', 'uuid'], 'reference' => ['required', 'string', 'max:120'], 'review_confirmed' => ['required', 'accepted'],
            'lines' => ['required', 'array', 'list', 'min:2', 'max:20'], 'lines.*' => ['required', 'array:payment_id,sale_revision,review_revision,expected_net_amount,observed_amount'],
            'lines.*.payment_id' => ['required', 'integer', 'min:1', 'distinct'], 'lines.*.sale_revision' => ['required', 'integer', 'min:1'], 'lines.*.review_revision' => ['required', 'integer', 'min:0'],
            'lines.*.expected_net_amount' => ['required', ...SaleTotals::cashRules()], 'lines.*.observed_amount' => ['required', ...SaleTotals::cashRules()],
            'tenant_id' => ['prohibited'], 'provider_confirmed' => ['prohibited']];
    }
}
