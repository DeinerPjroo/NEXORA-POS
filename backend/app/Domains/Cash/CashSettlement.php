<?php

namespace App\Domains\Cash;

use App\Domains\Sales\PaymentReviewState;
use App\Models\CashSession;
use App\Models\Payment;
use App\Models\PaymentVerificationRequest;
use App\Models\SaleRefund;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CashSettlement
{
    public function read(CashSession $session): array
    {
        Gate::authorize('cash.view');
        Gate::authorize('sales.view');

        return DB::transaction(function () use ($session) {
            $session = CashSession::findOrFail($session->id);
            $payments = Payment::where('cash_session_id', $session->id)->with('sale:id,tenant_id,branch_id,currency,revision,total', 'latestReview')->orderBy('id')->limit(20001)->get();
            $refunds = SaleRefund::where('cash_session_id', $session->id)->with('payment.sale:id,tenant_id,branch_id,currency,revision')->orderBy('id')->limit(20001)->get();
            $pending = PaymentVerificationRequest::where('cash_session_id', $session->id)->where('status', 'pending')->limit(20001)->get(['id', 'amount', 'currency']);
            $movements = $session->movements()->limit(20001)->get();
            foreach ([$payments, $refunds, $pending, $movements] as $rows) {
                abort_if($rows->count() > 20000, 422, 'La sesion supera 20000 registros por tipo; requiere una consulta acotada.');
            }
            $methods = [];
            $group = function (Payment $payment) use (&$methods, $session) {
                abort_unless($payment->sale && $payment->sale->currency === $session->currency, 409, 'Revisa la moneda de los registros de caja.');
                $key = json_encode([$payment->payment_method_id, $payment->method, $payment->method_name, $payment->method_kind], JSON_THROW_ON_ERROR);
                $methods[$key] ??= ['code' => $payment->method, 'name' => $payment->method_name, 'kind' => $payment->method_kind, 'applied' => '0.0000', 'refunded' => '0.0000', 'net' => '0.0000', 'payment_count' => 0, 'refund_count' => 0, 'review_counts_current' => []];
                $methods[$key]['tips'] ??= ['applied_known' => '0.0000', 'refunded_known' => '0.0000', 'net_known' => '0.0000', 'payments_without_allocation' => 0, 'refunds_without_allocation' => 0];

                return $key;
            };
            foreach ($payments as $payment) {
                $key = $group($payment);
                $methods[$key]['applied'] = bcadd($methods[$key]['applied'], $payment->amount, 4);
                $methods[$key]['payment_count']++;
                if ($payment->tip_allocation_amount === null) {
                    $methods[$key]['tips']['payments_without_allocation']++;
                } else {
                    $methods[$key]['tips']['applied_known'] = bcadd($methods[$key]['tips']['applied_known'], $payment->tip_allocation_amount, 4);
                }
                $state = app(PaymentReviewState::class)->status($payment);
                $methods[$key]['review_counts_current'][$state] = ($methods[$key]['review_counts_current'][$state] ?? 0) + 1;
            }
            foreach ($refunds as $refund) {
                $key = $group($refund->payment);
                $methods[$key]['refunded'] = bcadd($methods[$key]['refunded'], $refund->amount, 4);
                $methods[$key]['refund_count']++;
                if ($refund->tip_allocation_amount === null) {
                    $methods[$key]['tips']['refunds_without_allocation']++;
                } else {
                    $methods[$key]['tips']['refunded_known'] = bcadd($methods[$key]['tips']['refunded_known'], $refund->tip_allocation_amount, 4);
                }
            }
            abort_if(count($methods) > 1000, 422, 'La consulta supera 1000 grupos de metodos historicos.');
            foreach ($methods as &$method) {
                $method['net'] = bcsub($method['applied'], $method['refunded'], 4);
                $method['tips']['net_known'] = bcsub($method['tips']['applied_known'], $method['tips']['refunded_known'], 4);
            }
            unset($method);
            $income = '0.0000';
            $expense = '0.0000';
            foreach ($movements as $movement) {
                if ($movement->type === 'income') {
                    $income = bcadd($income, $movement->amount, 4);
                } else {
                    $expense = bcadd($expense, $movement->amount, 4);
                }
            }
            $reserved = '0.0000';
            foreach ($pending as $request) {
                abort_unless($request->currency === $session->currency, 409, 'Revisa la moneda de las solicitudes.');
                $reserved = bcadd($reserved, $request->amount, 4);
            }
            $calculated = bcsub(bcadd($session->opening_amount, $income, 4), $expense, 4);
            $breakdown = app(CashMovementBreakdown::class)->read($session, $movements, $payments, $refunds);

            return ['collections' => app(CashPaymentSummary::class)->read($payments, $refunds), 'custody_current' => app(CashCustodySnapshot::class)->read($session), 'movement_breakdown' => $breakdown, 'session_id' => $session->id, 'session_revision' => $session->revision, 'currency' => $session->currency, 'as_of' => now()->toIso8601String(), 'basis' => 'posting_session', 'physical' => ['opening' => $session->opening_amount, 'income' => $income, 'expense' => $expense, 'calculated_expected' => $calculated, 'recorded_expected' => $session->expected_amount, 'matches_ledger' => bccomp($calculated, $session->expected_amount, 4) === 0, 'counted' => $session->counted_amount, 'difference' => $session->difference], 'methods' => array_values($methods), 'pending_verification' => ['count' => $pending->count(), 'amount' => $reserved]];
        });
    }
}
