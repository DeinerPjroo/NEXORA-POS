<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RecipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('recipes.view') && $this->user()->can('recipes.manage');
    }

    public function rules(): array
    {
        $quantity = ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,4})?$/D', 'gt:0'];

        return [
            'tenant_id' => ['prohibited'], 'idempotency_key' => ['required', 'uuid'],
            'revision' => ['required', 'integer', 'min:0'], 'product_id' => ['required', 'integer', 'min:1'],
            'product_revision' => ['required', 'integer', 'min:1'], 'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'], 'yield_quantity' => $quantity,
            'yield_unit' => ['required', 'in:unit,kg,l,g,ml'], 'portions' => ['required', 'integer', 'min:1', 'max:100000'],
            'waste_percent' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]?)(?:\.[0-9]{1,2})?$/D'],
            'is_active' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:3', 'max:250'],
            'ingredients' => ['required', 'array', 'min:1', 'max:100'],
            'ingredients.*' => ['array:inventory_item_id,quantity,unit'],
            'ingredients.*.inventory_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'ingredients.*.quantity' => $quantity, 'ingredients.*.unit' => ['required', 'in:unit,kg,l,g,ml'],
        ];
    }
}
