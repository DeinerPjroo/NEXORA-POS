<?php

namespace App\Http\Requests;

use App\Domains\Customers\SaveCoupon;
use Illuminate\Foundation\Http\FormRequest;

final class CouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        SaveCoupon::authorize(true);

        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->isMethod('POST')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');
        $required = $create ? 'required' : 'prohibited';

        return [
            'idempotency_key' => ['required', 'uuid'], 'tenant_id' => ['prohibited'],
            'branch_id' => [$required, 'integer', 'min:1'],
            'revision' => [$create ? 'prohibited' : 'required', 'integer', 'min:1'],
            'code' => [$required, 'string', 'regex:/^[A-Z0-9_-]{1,30}$/D'],
            'name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:300'],
            'is_active' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:3', 'max:250'],
            'expected_currency' => [$required, 'string', 'size:3'], 'expected_timezone' => [$required, 'string', 'max:64'],
            'discount_amount' => [$required, 'string', 'regex:/^(?:0|[1-9][0-9]{0,12})\.[0-9]{2}$/D'],
            'minimum_subtotal' => [$required, 'string', 'regex:/^(?:0|[1-9][0-9]{0,12})\.[0-9]{2}$/D'],
            'maximum_uses' => [$required, 'integer', 'min:1', 'max:1000000'],
            'starts_on' => [$required, 'date_format:Y-m-d'], 'ends_on' => [$required, 'date_format:Y-m-d'],
            'channels' => [$required, 'array', 'min:1', 'max:3'], 'channels.*' => ['string', 'distinct', 'in:dine_in,takeaway,delivery'],
        ];
    }
}
