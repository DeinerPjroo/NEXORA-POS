<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ActivityReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission($this->routeIs('reports.expenses') ? 'cash.view' : 'orders.view');
    }

    public function rules(): array
    {
        return ['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'branch_id' => ['sometimes', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $this->user()->tenant_id)],
            'channel' => [$this->routeIs('reports.expenses') ? 'prohibited' : 'sometimes', Rule::in(['dine_in', 'takeaway', 'delivery'])],
            'tenant_id' => ['prohibited']];
    }
}
