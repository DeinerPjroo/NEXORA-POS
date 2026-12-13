<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class PaymentCapturePairing extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['secret', 'device_secret', 'secret_hash', 'session_fingerprint', 'pair_key'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'device_secret' => 'encrypted', 'commercial_context' => 'array', 'actor_mfa_version' => 'integer', 'lease_minutes' => 'integer', 'device_id' => 'integer', 'expires_at' => 'datetime', 'revoked_at' => 'datetime', 'consumed_at' => 'datetime'];
    }
}
