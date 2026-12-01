<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryConsumptionPolicy extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['low_capacity_threshold' => 'integer', 'revision' => 'integer', 'is_enabled' => 'boolean', 'allow_unassigned' => 'boolean', 'allow_fefo' => 'boolean', 'consume_without_kitchen' => 'boolean'];
    }
}
