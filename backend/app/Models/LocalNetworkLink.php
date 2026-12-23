<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class LocalNetworkLink extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'created_at' => 'immutable_datetime', 'invite_expires_at' => 'immutable_datetime', 'claim_expires_at' => 'immutable_datetime', 'device_expires_at' => 'immutable_datetime', 'last_seen_at' => 'immutable_datetime'];
    }

    protected $hidden = ['invite_hash', 'claim_hash', 'device_hash', 'issuer_password_stamp'];
}
