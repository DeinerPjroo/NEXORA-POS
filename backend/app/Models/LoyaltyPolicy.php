<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class LoyaltyPolicy extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'schema_version' => 'integer', 'is_enabled' => 'boolean', 'step_amount' => 'decimal:4', 'points_per_step' => 'integer', 'effective_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
