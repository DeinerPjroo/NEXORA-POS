<?php

namespace App\Domains\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryLotBalance;
use App\Models\InventoryLotReceipt;
use Carbon\CarbonImmutable;

final class PreparationStock
{
    public function lots(int $branch, int $item, CarbonImmutable $now)
    {
        return InventoryLotReceipt::where('branch_id', $branch)->where('inventory_item_id', $item)
            ->whereNotNull('expires_on')->whereHas('lotBalance', fn ($q) => $q->where('quantity', '>', '0'))
            ->with('lotBalance')->orderBy('expires_on')->orderBy('id')->get()
            ->filter(fn ($r) => $r->expires_on->format('Y-m-d') >= $now->setTimezone($r->timezone)->format('Y-m-d'));
    }

    public function available(int $branch, int $item, bool $fefo, bool $unassigned, CarbonImmutable $now): array
    {
        $balance = InventoryBalance::where('branch_id', $branch)->where('inventory_item_id', $item)->first();
        $free = bcsub($balance?->quantity ?? '0', InventoryLotBalance::total($branch, $item), 4);
        abort_if(bccomp($free, '0', 4) < 0, 409, 'Las existencias asignadas requieren revisión.');
        $lots = '0.0000';
        if ($fefo) {
            foreach ($this->lots($branch, $item, $now) as $receipt) {
                $lots = bcadd($lots, $receipt->lotBalance->quantity, 4);
            }
        }

        return ['available_quantity' => bcadd($lots, $unassigned ? $free : '0', 4), 'eligible_lot_quantity' => $lots, 'authorized_unassigned_quantity' => $unassigned ? $free : '0.0000', 'stock_revision' => $balance?->revision ?? 0];
    }
}
