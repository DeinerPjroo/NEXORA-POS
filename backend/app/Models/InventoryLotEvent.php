<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryLotEvent extends Model
{
    use AppendOnly,BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['before_quantity' => 'decimal:4', 'after_quantity' => 'decimal:4', 'difference' => 'decimal:4', 'created_at' => 'datetime', 'confirmed_quantity' => 'boolean'];
    }
}
