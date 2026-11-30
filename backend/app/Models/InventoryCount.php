<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryCount extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['lot_before_quantity' => 'decimal:4', 'lot_counted_quantity' => 'decimal:4', 'before_quantity' => 'decimal:4', 'counted_quantity' => 'decimal:4', 'difference' => 'decimal:4', 'confirmed_count' => 'boolean', 'balance_revision' => 'integer', 'created_at' => 'datetime'];
    }
}
