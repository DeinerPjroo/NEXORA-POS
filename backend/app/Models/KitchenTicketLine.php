<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class KitchenTicketLine extends Model
{
    use AppendOnly, BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    public function itemChange(): HasOne
    {
        return $this->hasOne(OrderItemChange::class, 'order_item_id', 'order_item_id');
    }

    public function preparationCorrections(): HasMany
    {
        return $this->hasMany(PreparationCorrection::class, 'order_item_id', 'order_item_id')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function consumption()
    {
        return $this->hasOne(InventoryConsumption::class, 'order_item_id', 'order_item_id');
    }

    public function consumptionAlias()
    {
        return $this->hasOne(InventoryConsumptionAlias::class, 'order_item_id', 'order_item_id');
    }
}
