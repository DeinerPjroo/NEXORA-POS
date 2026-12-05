<?php

namespace App\Domains\Customers;

use App\Domains\Identity\Audit;
use App\Domains\Sales\SaleProductRevenue;
use App\Models\Customer;
use App\Models\LoyaltyPolicy;
use App\Models\OrderDelivery;
use App\Models\Sale;
use App\Models\SaleLoyaltySnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CaptureSaleLoyalty
{
    public function execute(User $actor, Sale $sale, ?array $redemption = null): SaleLoyaltySnapshot
    {
        abort_unless(DB::transactionLevel() > 0, 500, 'El snapshot requiere la transacción de venta.');
        $policy = LoyaltyPolicy::where('branch_id', $sale->branch_id)->where('effective_at', '<=', $sale->created_at)->orderByDesc('revision')->first();
        $data = ['branch_id' => $sale->branch_id, 'sale_id' => $sale->id, 'actor_id' => $actor->id, 'currency' => $sale->currency, 'schema_version' => 1, 'loyalty_policy_id' => $policy?->id, 'policy_revision' => $policy?->revision, 'step_amount' => $policy?->step_amount, 'points_per_step' => $policy?->points_per_step, 'basis' => $policy?->basis, 'rounding' => $policy?->rounding, 'refund_rule' => 'reverse_all', 'status' => 'no_policy', 'captured_at' => $sale->created_at];
        if ($redemption) {
            $data += ['customer_id' => $redemption['customer_id'], 'customer_name' => $redemption['customer_name']];
        }
        if ($policy) {
            $data['status'] = ! $policy->is_enabled ? 'disabled' : ($policy->currency !== $sale->currency ? 'currency_mismatch' : 'eligible');
        }
        if ($data['status'] === 'eligible') {
            abort_unless(in_array($policy->schema_version, [1, 2], true) && $policy->basis === 'product_net_ex_tax' && $policy->rounding === 'floor_steps', 409, 'La regla de puntos no es compatible.');
            // Solo identidad persistida: no deducir clientes por nombre o teléfono.
            $order = $sale->order()->firstOrFail(['id', 'channel', 'customer_id']);
            $id = $order->channel === 'delivery' ? OrderDelivery::where('order_id', $sale->order_id)->value('customer_id') : $order->customer_id;
            $customer = $id ? Customer::where('branch_id', $sale->branch_id)->find($id) : null;
            if (! $customer || ! $customer->is_active) {
                $data['status'] = $customer ? 'inactive_customer' : 'no_customer';
            } else {
                $data += ['customer_id' => $customer->id, 'customer_name' => $customer->name];
                $revenue = app(SaleProductRevenue::class)->items($sale);
                if (! $revenue['complete']) {
                    $data['status'] = 'revenue_unknown';
                } else {
                    $base = '0.0000';
                    foreach ($revenue['amounts'] as $amount) {
                        $base = bcadd($base, $amount, 4);
                    }
                    $data += ['base_amount' => $base, 'potential_points' => bcmul(bcdiv($base, $policy->step_amount, 0), (string) $policy->points_per_step, 0)];
                }
            }
        }
        $snapshot = SaleLoyaltySnapshot::create($data);
        Audit::record('customer.loyalty.captured', 'Se conservó la regla de acumulación de la nueva venta.', $actor, ['sale_id' => $sale->id, 'sale_loyalty_snapshot_id' => $snapshot->id, 'status' => $snapshot->status]);

        return $snapshot;
    }
}
