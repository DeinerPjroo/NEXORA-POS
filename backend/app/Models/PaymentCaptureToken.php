<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class PaymentCaptureToken extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['secret', 'secret_hash', 'file_sha256', 'upload_key'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'capture_id' => 'integer', 'evidence_id' => 'integer', 'expires_at' => 'datetime', 'revoked_at' => 'datetime', 'consumed_at' => 'datetime'];
    }
}
