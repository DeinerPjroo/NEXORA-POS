<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryConsumptionEntry extends Model
{
    use AppendOnly,BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    public function consumption()
    {
        return $this->belongsTo(InventoryConsumption::class, 'inventory_consumption_id');
    }

    public function resolutions()
    {
        return $this->hasMany(InventoryConsumptionResolution::class)->orderBy('revision');
    }

    public function lotEvent()
    {
        return $this->hasOne(InventoryLotEvent::class, 'inventory_movement_id', 'inventory_movement_id');
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }
}
