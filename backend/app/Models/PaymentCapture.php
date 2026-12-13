<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class PaymentCapture extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['capture_device_id' => 'integer', 'amount' => 'decimal:4', 'revision' => 'integer', 'order_revision' => 'integer', 'method_revision' => 'integer', 'actor_mfa_version' => 'integer', 'instrument_id' => 'integer', 'instrument_revision' => 'integer', 'evidence_id' => 'integer', 'commercial_context' => 'array', 'expires_at' => 'datetime'];
    }
}
