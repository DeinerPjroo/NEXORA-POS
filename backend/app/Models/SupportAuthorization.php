<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class SupportAuthorization extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}
