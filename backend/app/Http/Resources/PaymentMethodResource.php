<?php

namespace App\Http\Resources;

use App\Domains\Sales\PaymentMethodPolicy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PaymentMethodResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [...$this->resource->only('id', 'code', 'name', 'kind', 'is_active', 'is_system', 'revision'), 'verification_available' => $this->resource->getAttribute('verification_available') ?? false, 'capture_devices_available' => $this->resource->getAttribute('capture_devices_available') ?? true, 'capture_qr_available' => $this->resource->getAttribute('capture_qr_available') ?? true, 'evidence_available' => $this->resource->getAttribute('evidence_available') ?? true, 'partial_mixed_available' => $this->resource->getAttribute('partial_mixed_available') ?? true, 'instrument_available' => $this->resource->getAttribute('instrument_available') ?? true, 'configuration' => PaymentMethodPolicy::effective($this->resource), 'provenance' => 'operator'];
    }
}
