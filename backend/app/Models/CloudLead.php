<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CloudLead extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['request_key', 'request_hash', 'fingerprint', 'challenge_hash', 'policy_hash'];

    protected function casts(): array
    {
        return ['contact' => 'encrypted:array', 'plan' => 'array', 'revision' => 'integer', 'consented_at' => 'immutable_datetime'];
    }
}
