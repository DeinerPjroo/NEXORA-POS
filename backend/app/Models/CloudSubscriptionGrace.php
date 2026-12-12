<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use Illuminate\Database\Eloquent\Model;

final class CloudSubscriptionGrace extends Model
{
    use AppendOnly;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'schema_version' => 'integer', 'granted_days' => 'integer', 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'created_at' => 'datetime'];
    }
}
