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
            'kind' => ['sometimes', 'in:product,virtual'],
            'variant_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'prohibited_if:kind,virtual'],
            'revision' => ['required', 'integer', 'min:0'], 'product_id' => ['required_unless:kind,virtual', 'nullable', 'integer', 'min:1', 'prohibited_if:kind,virtual'],
            'product_revision' => ['required_unless:kind,virtual', 'nullable', 'integer', 'min:1', 'prohibited_if:kind,virtual'], 'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'], 'yield_quantity' => $quantity,
            'yield_unit' => ['required', 'in:unit,kg,l,g,ml'], 'portions' => ['required', 'integer', 'min:1', 'max:100000'],
            'waste_percent' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]?)(?:\.[0-9]{1,2})?$/D'],
            'is_active' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:3', 'max:250'],
            'ingredients' => ['present', 'array', 'max:100'],
            'components' => ['sometimes', 'array', 'max:20'],
            'components.*' => ['array:subrecipe_version_id,quantity,unit'],
            'components.*.subrecipe_version_id' => ['required', 'integer', 'min:1', 'distinct'],
            'components.*.quantity' => $quantity,
            'components.*.unit' => ['required', 'in:unit,kg,l,g,ml'],
            'ingredients.*' => ['array:inventory_item_id,quantity,unit'],
            'ingredients.*.inventory_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'ingredients.*.quantity' => $quantity, 'ingredients.*.unit' => ['required', 'in:unit,kg,l,g,ml'],
            'modifier_rules' => ['sometimes', 'array', 'max:160'],
            'modifier_rules.*' => ['array:modifier_option_id,mode,effects'],
            'modifier_rules.*.modifier_option_id' => ['required', 'integer', 'min:1', 'distinct'],
            'modifier_rules.*.mode' => ['required', 'in:effects,none'],
            'modifier_rules.*.effects' => ['present', 'array', 'max:20'],
            'modifier_rules.*.effects.*' => ['array:inventory_item_id,direction,quantity,unit'],
            'modifier_rules.*.effects.*.inventory_item_id' => ['required', 'integer', 'min:1'],
            'modifier_rules.*.effects.*.direction' => ['required', 'in:add,remove'],
            'modifier_rules.*.effects.*.quantity' => $quantity,
            'modifier_rules.*.effects.*.unit' => ['required', 'in:unit,kg,l,g,ml'],
        ];
    }
}
