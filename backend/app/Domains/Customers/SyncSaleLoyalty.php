<?php

namespace App\Domains\Customers;

use App\Domains\Identity\Audit;
use App\Domains\Sales\SaleBalance;
use App\Models\LoyaltyEntry;
use App\Models\Sale;
use App\Models\SaleLoyaltySnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SyncSaleLoyalty
{
    // El llamador conserva Tenant y venta bloqueados en la transacción financiera.
    public function execute(User $actor, Sale $sale): void
    {
        abort_unless(DB::transactionLevel() > 0, 500, 'Los puntos requieren la transacción de venta.');
        app(LoyaltyRedemption::class)->restore($actor, $sale);
        $snapshot = SaleLoyaltySnapshot::where('sale_id', $sale->id)->first();
        if (! $snapshot || $snapshot->status !== 'eligible' || bccomp($snapshot->potential_points, '0', 0) <= 0) {
            return;
        }
        $sale->load('payments', 'refunds');
        $balance = app(SaleBalance::class)->amounts($sale);
        $earned = LoyaltyEntry::where('sale_loyalty_snapshot_id', $snapshot->id)->where('kind', 'earn')->first();
        $refunded = bccomp($balance['refunded_amount'], '0', 4) > 0 || $sale->status === 'refunded';
        if ($refunded && (! $earned || LoyaltyEntry::where('sale_loyalty_snapshot_id', $snapshot->id)->where('kind', 'reverse')->exists())) {
            return;
        }
        if (! $refunded && ($earned || $sale->status !== 'paid' || bccomp($balance['balance_due'], '0', 4) !== 0)) {
            return;
        }
        $kind = $refunded ? 'reverse' : 'earn';
        $entry = LoyaltyEntry::create(['branch_id' => $sale->branch_id, 'customer_id' => $snapshot->customer_id, 'sale_id' => $sale->id, 'sale_loyalty_snapshot_id' => $snapshot->id, 'actor_id' => $actor->id, 'kind' => $kind, 'points' => $earned?->points ?? $snapshot->potential_points, 'original_entry_id' => $refunded ? $earned->id : null, 'created_at' => now()]);
        Audit::record('customer.loyalty.'.$kind, $refunded ? 'Se revirtieron los puntos de la venta por devolución.' : 'Se acreditaron puntos al saldar la venta.', $actor, ['sale_id' => $sale->id, 'loyalty_entry_id' => $entry->id, 'original_entry_id' => $entry->original_entry_id]);
    }
}
