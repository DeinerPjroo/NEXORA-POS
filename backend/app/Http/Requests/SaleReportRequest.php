<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaleReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('sales.view') && ($this->input('group_by') !== 'employee' || $this->user()->hasPermission('team.view')) && (! $this->routeIs('reports.products') || $this->user()->hasPermission('orders.view'));
    }

    public function rules(): array
    {
        return ['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'branch_id' => ['sometimes', 'nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $this->user()->tenant_id)],
            'discounts_only' => [$this->routeIs('reports.products') ? 'prohibited' : 'sometimes', 'boolean'],
            'group_by' => ['sometimes', Rule::in($this->routeIs('reports.products') ? ['category'] : ['employee'])],
            'channel' => ['sometimes', 'nullable', Rule::in(['dine_in', 'takeaway', 'delivery'])], 'tenant_id' => ['prohibited']];
    }
}
