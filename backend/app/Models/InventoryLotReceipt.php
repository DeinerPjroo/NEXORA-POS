<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryLotReceipt extends Model
{
    use AppendOnly,BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    public function lotBalance()
    {
        return $this->hasOne(InventoryLotBalance::class);
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'expires_on' => 'date:Y-m-d', 'created_at' => 'datetime', 'confirmed_received' => 'boolean'];
    }
}
