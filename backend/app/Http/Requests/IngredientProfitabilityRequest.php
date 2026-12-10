<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class IngredientProfitabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('recipes.view') && $this->user()->can('catalog.costs') && $this->user()->can('sales.view') && $this->user()->can('orders.view');
    }

    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'branch_id' => ['required', 'integer', 'min:1'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d'], 'cost_as_of' => ['sometimes', 'date_format:Y-m-d'], 'currency' => ['sometimes', 'in:COP,USD,EUR'], 'page' => ['sometimes', 'integer', 'min:1'], 'sort' => ['sometimes', 'in:margin_desc,margin_asc,cost_desc,food_cost_desc'], 'scope' => ['sometimes', 'in:page,filter'], 'export' => ['sometimes', 'boolean']];
    }
}
