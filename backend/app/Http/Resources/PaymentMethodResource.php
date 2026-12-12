<?php

namespace App\Http\Resources;

use App\Domains\Sales\PaymentMethodPolicy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PaymentMethodResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [...$this->resource->only('id', 'code', 'name', 'kind', 'is_active', 'is_system', 'revision'), 'configuration' => PaymentMethodPolicy::effective($this->resource), 'provenance' => 'operator'];
    }
}
