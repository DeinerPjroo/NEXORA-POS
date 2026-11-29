<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryMovement extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    public function lotEvent()
    {
        return $this->hasOne(InventoryLotEvent::class);
    }

    public function lotReceipt()
    {
        return $this->hasOne(InventoryLotReceipt::class);
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'before_quantity' => 'decimal:4', 'after_quantity' => 'decimal:4', 'created_at' => 'datetime'];
    }
}
