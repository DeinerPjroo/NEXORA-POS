<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryLotBalance extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'revision' => 'integer'];
    }

    public static function total(int $branch, int $item): string
    {
        $total = '0.0000';
        foreach (self::where('branch_id', $branch)->where('inventory_item_id', $item)->pluck('quantity') as $quantity) {
            $total = bcadd($total, $quantity, 4);
        }

        return $total;
    }
}
