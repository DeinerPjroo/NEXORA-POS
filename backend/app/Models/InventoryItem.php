<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryItem extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    public function balances()
    {
        return $this->hasMany(InventoryBalance::class);
    }
}
