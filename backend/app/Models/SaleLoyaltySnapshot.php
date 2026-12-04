<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class SaleLoyaltySnapshot extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['schema_version' => 'integer', 'policy_revision' => 'integer', 'step_amount' => 'decimal:4', 'points_per_step' => 'integer', 'base_amount' => 'decimal:4', 'potential_points' => 'decimal:0', 'captured_at' => 'immutable_datetime'];
    }
}
