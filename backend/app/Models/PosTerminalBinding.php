<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class PosTerminalBinding extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['credential_hash'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'expires_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
