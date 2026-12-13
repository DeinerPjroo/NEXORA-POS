<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class PaymentCaptureDevice extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['secret_hash', 'session_fingerprint'];

    protected function casts(): array
    {
        return ['actor_mfa_version' => 'integer', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
