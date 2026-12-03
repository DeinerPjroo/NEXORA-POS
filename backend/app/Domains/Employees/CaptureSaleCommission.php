<?php

namespace App\Domains\Employees;

use App\Domains\Identity\Audit;
use App\Domains\Sales\SaleProductRevenue;
use App\Domains\Sales\SaleTotals;
use App\Models\CommissionPolicy;
use App\Models\Sale;
use App\Models\SaleCommissionSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CaptureSaleCommission
{
    public function execute(User $actor, Sale $sale): SaleCommissionSnapshot
    {
        abort_unless(DB::transactionLevel() > 0, 500, 'El snapshot requiere la transaccion de venta.');
        $policy = CommissionPolicy::where('branch_id', $sale->branch_id)->where('effective_at', '<=', $sale->created_at)->orderByDesc('revision')->first();
        $data = ['branch_id' => $sale->branch_id, 'sale_id' => $sale->id, 'actor_id' => $actor->id, 'currency' => $sale->currency, 'schema_version' => 1, 'commission_policy_id' => $policy?->id, 'policy_revision' => $policy?->revision, 'percentage' => $policy?->percentage, 'basis' => $policy?->basis, 'attribution' => $policy?->attribution, 'status' => 'no_policy', 'captured_at' => $sale->created_at];
        if ($policy) {
            $data['status'] = ! $policy->is_enabled ? 'disabled' : ($policy->currency !== $sale->currency ? 'currency_mismatch' : 'ready');
        }
        if ($data['status'] === 'ready') {
            abort_unless($policy->schema_version === 1 && $policy->basis === 'product_net_ex_tax', 409, 'La regla de comisiones no es compatible.');
            $order = $sale->order;
            $employeeId = $policy->attribution === 'order_creator' ? $order->created_by : ($order->channel === 'dine_in' && ($order->dining_snapshot['version'] ?? null) === 1 ? ($order->dining_snapshot['waiter_id'] ?? null) : null);
            $employee = $employeeId ? User::where('tenant_id', $actor->tenant_id)->find($employeeId) : null;
            if (! $employee) {
                $data['status'] = 'missing_employee';
            } else {
                $data += ['employee_id' => $employee->id, 'employee_name' => $employee->name];
                $revenue = app(SaleProductRevenue::class)->items($sale);
                if (! $revenue['complete']) {
                    $data['status'] = 'revenue_unknown';
                } else {
                    $base = '0.0000';
                    foreach ($revenue['amounts'] as $amount) {
                        $base = bcadd($base, $amount, 4);
                    }
                    $data += ['base_amount' => $base, 'commission_amount' => SaleTotals::round(bcdiv(bcmul($base, $policy->percentage, 8), '100', 8))];
                }
            }
        }
        $snapshot = SaleCommissionSnapshot::create($data);
        Audit::record('employee.commission.captured', 'Se conservo la regla y atribucion de la venta, sin liquidar ni pagar comisiones.', $actor, ['sale_id' => $sale->id, 'sale_commission_snapshot_id' => $snapshot->id, 'status' => $snapshot->status]);

        return $snapshot;
    }
}
