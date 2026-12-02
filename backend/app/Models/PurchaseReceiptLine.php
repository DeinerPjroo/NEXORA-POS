<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class PurchaseReceiptLine extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    public function lotReceipt()
    {
        return $this->belongsTo(InventoryLotReceipt::class, 'inventory_lot_receipt_id');
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }
}
