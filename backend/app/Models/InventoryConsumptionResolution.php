<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryConsumptionResolution extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    public function entry()
    {
        return $this->belongsTo(InventoryConsumptionEntry::class, 'inventory_consumption_entry_id');
    }

    protected function casts(): array
    {
        return ['revision' => 'integer', 'quantity' => 'decimal:4', 'before_remaining' => 'decimal:4', 'after_remaining' => 'decimal:4', 'confirmed_quantity' => 'boolean', 'created_at' => 'datetime'];
    }
}
