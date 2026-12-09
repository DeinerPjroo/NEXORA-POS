<?php

namespace App\Domains\Sales;

use Illuminate\Validation\Rule;

final class SaleAdjustmentRules
{
    public static function rules(): array
    {
        return [
            'coupon_code' => ['sometimes', 'string', 'regex:/^[A-Z0-9_-]{1,30}$/D'],
            'coupon_revision' => ['sometimes', 'integer', 'min:1'],
            'expected_coupon_uses' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'coupon_redemption' => ['prohibited'],

            'loyalty_points' => ['sometimes', 'string', 'regex:/^(?:0|[1-9][0-9]{0,29})$/D'],
            'loyalty_policy_revision' => ['required_with:loyalty_points', 'integer', 'min:1'],
            'expected_loyalty_balance' => ['required_with:loyalty_points', 'string', 'regex:/^-?(?:0|[1-9][0-9]{0,37})$/D'],
            'loyalty_discount' => ['prohibited'], 'loyalty_redemption' => ['prohibited'],
            'discount_type' => ['sometimes', Rule::in(['fixed', 'percentage'])],
            'discount_amount' => ['required_unless:discount_type,percentage', 'prohibited_if:discount_type,percentage', ...SaleTotals::cashRules()],
            'discount_value' => ['required_if:discount_type,percentage', 'prohibited_unless:discount_type,percentage', 'string', 'regex:/^(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,2})?$/D', 'numeric', 'between:0,100'],
            'tip_amount' => ['sometimes', ...SaleTotals::cashRules()],
        ];
    }

    public static function positive(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?$/D', $value) && bccomp($value, '0', 4) > 0;
    }
}
