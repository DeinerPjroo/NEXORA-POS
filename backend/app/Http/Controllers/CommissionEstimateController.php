<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Employees\SaveCommissionPolicy;
use App\Domains\Sales\SaleBalance;
use App\Models\Branch;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CommissionEstimateController extends Controller
{
    public function __invoke(Request $r)
    {
        SaveCommissionPolicy::authorize();
        Gate::authorize('sales.view');
        Gate::authorize('orders.view');
        CloudEntitlements::assertModules($r->user()->tenant_id, ['commissions']);
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d'], 'expected_timezone' => ['required', 'timezone'], 'currency' => ['required', 'string', 'size:3'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);

        return DB::transaction(function () use ($r, $d) {
            $timezone = $r->user()->tenant()->firstOrFail()->timezone;
            abort_unless($timezone === $d['expected_timezone'], 409, 'La zona horaria cambio. Actualiza la consulta.');
            $from = CarbonImmutable::parse($d['from'], $timezone)->startOfDay();
            $to = CarbonImmutable::parse($d['to'], $timezone)->startOfDay()->addDay();
            abort_unless($to->greaterThan($from) && $to->lessThanOrEqualTo($from->addDays(93)), 422, 'Consulta hasta 93 dias por vez.');
            $sales = Sale::where('branch_id', $d['branch_id'])->where('currency', $d['currency'])->where('created_at', '>=', $from->setTimezone(config('app.timezone')))->where('created_at', '<', $to->setTimezone(config('app.timezone')))->with('payments', 'refunds', 'commissionSnapshot')->latest('id')->paginate(20);
            $rows = [];
            $base = '0.0000';
            $amount = '0.0000';
            $eligible = 0;
            foreach ($sales as $sale) {
                $snapshot = $sale->commissionSnapshot;
                $state = $snapshot?->status ?? 'snapshot_missing';
                $balance = app(SaleBalance::class)->amounts($sale);
                if (bccomp($balance['refunded_amount'], '0', 4) > 0 || $sale->status === 'refunded') {
                    $state = 'refunded';
                } elseif ($sale->status !== 'paid' || bccomp($balance['balance_due'], '0', 4) !== 0) {
                    $state = 'pending_payment';
                }
                if ($state === 'ready') {
                    $base = bcadd($base, $snapshot->base_amount, 4);
                    $amount = bcadd($amount, $snapshot->commission_amount, 4);
                    $eligible++;
                }
                $rows[] = ['sale_id' => $sale->id, 'receipt_number' => $sale->receipt_number, 'created_at' => $sale->created_at->toIso8601String(), 'status' => $state, 'employee_id' => $snapshot?->employee_id, 'employee_name' => $snapshot?->employee_name, 'policy_revision' => $snapshot?->policy_revision, 'attribution' => $snapshot?->attribution, 'percentage' => $snapshot?->percentage, 'base_amount' => $snapshot?->base_amount, 'commission_amount' => $state === 'ready' ? $snapshot->commission_amount : null];
            }

            return ['data' => $rows, 'meta' => ['current_page' => $sales->currentPage(), 'last_page' => $sales->lastPage(), 'per_page' => 20, 'total' => $sales->total(), 'from' => $sales->firstItem(), 'to' => $sales->lastItem()], 'summary' => ['scope' => 'page', 'eligible_sales' => $eligible, 'excluded_sales' => $sales->count() - $eligible, 'base_amount' => $base, 'commission_amount' => $amount, 'currency' => $d['currency']], 'timezone' => $timezone];
        });
    }
}
