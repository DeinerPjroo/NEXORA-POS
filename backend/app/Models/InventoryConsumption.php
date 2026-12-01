<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryConsumption extends Model
{
    use AppendOnly,BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['cost_snapshot'];

    protected function casts(): array
    {
        return ['recipe_snapshot' => 'array', 'cost_snapshot' => 'array', 'created_at' => 'datetime'];
    }

    public function entries()
    {
        return $this->hasMany(InventoryConsumptionEntry::class);
    }

    public function aliases()
    {
        return $this->hasMany(InventoryConsumptionAlias::class);
    }
}
