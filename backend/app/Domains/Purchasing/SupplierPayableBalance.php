<?php

namespace App\Domains\Purchasing;

use App\Models\SupplierCredit;
use App\Models\SupplierPayable;
use App\Models\SupplierPayment;
use App\Models\SupplierRecovery;
use Illuminate\Support\Collection;

final class SupplierPayableBalance
{
    public function calculate(SupplierPayable $payable): array
    {
        return $this->fromPayments($payable, SupplierPayment::where('supplier_payable_id', $payable->id)->orderBy('revision')->get(['amount', 'revision']), SupplierCredit::where('supplier_payable_id', $payable->id)->orderBy('revision')->get(['amount', 'revision']), SupplierRecovery::where('supplier_payable_id', $payable->id)->get(['amount', 'revision']));
    }

    public function calculateMany(Collection $payables): array
    {
        $payments = SupplierPayment::whereIn('supplier_payable_id', $payables->modelKeys())->orderBy('revision')->limit(50001)->get(['supplier_payable_id', 'amount', 'revision']);
        abort_if($payments->count() > 50000, 422, 'La consulta supera 50000 pagos. Acota la sucursal o los vencimientos.');
        $groups = $payments->groupBy('supplier_payable_id');
        $credits = SupplierCredit::whereIn('supplier_payable_id', $payables->modelKeys())->orderBy('revision')->limit(50001)->get(['supplier_payable_id', 'amount', 'revision']);
        abort_if($credits->count() + $payments->count() > 50000, 422, 'La consulta supera 50000 pagos y ajustes. Acota la sucursal o los vencimientos.');
        $creditGroups = $credits->groupBy('supplier_payable_id');
        $recoveries = SupplierRecovery::whereIn('supplier_payable_id', $payables->modelKeys())->limit(50001)->get(['supplier_payable_id', 'amount', 'revision']);
        abort_if($recoveries->count() + $credits->count() + $payments->count() > 50000, 422, 'La consulta supera 50000 movimientos. Acota la sucursal o los vencimientos.');
        $recoveryGroups = $recoveries->groupBy('supplier_payable_id');

        return $payables->mapWithKeys(fn ($payable) => [$payable->id => $this->fromPayments($payable, $groups->get($payable->id, collect()), $creditGroups->get($payable->id, collect()), $recoveryGroups->get($payable->id, collect()))])->all();
    }

    public function paymentBalance(SupplierPayment $payment): array
    {
        return $this->remaining($payment, SupplierRecovery::where('supplier_payment_id', $payment->id)->get(['amount']));
    }

    public function paymentBalances(Collection $payments): array
    {
        $recoveries = SupplierRecovery::whereIn('supplier_payment_id', $payments->modelKeys())->limit(50001)->get(['supplier_payment_id', 'amount']);
        abort_if($recoveries->count() > 50000, 422, 'Acota la consulta de recuperaciones.');
        $groups = $recoveries->groupBy('supplier_payment_id');

        return $payments->mapWithKeys(fn ($payment) => [$payment->id => $this->remaining($payment, $groups->get($payment->id, collect()))])->all();
    }

    private function remaining(SupplierPayment $payment, Collection $recoveries): array
    {
        $recovered = '0.0000';
        foreach ($recoveries as $recovery) {
            $recovered = bcadd($recovered, $recovery->amount, 4);
        }
        $remaining = bcsub($payment->amount, $recovered, 4);
        abort_if(bccomp($remaining, '0', 4) < 0, 409, 'El remanente del pago requiere revision.');

        return ['recovered' => $recovered, 'recoverable' => $remaining];
    }

    private function fromPayments(SupplierPayable $payable, Collection $payments, Collection $credits, Collection $recoveries): array
    {
        $paid = '0.0000';
        $revision = $payable->revision;
        foreach ($payments as $payment) {
            $paid = bcadd($paid, $payment->amount, 4);
            $revision = max($revision, $payment->revision);
        }
        $credited = '0.0000';
        foreach ($credits as $credit) {
            $credited = bcadd($credited, $credit->amount, 4);
            $revision = max($revision, $credit->revision);
        }
        $adjusted = bcsub($payable->amount, $credited, 4);
        $due = bcsub($adjusted, $paid, 4);
        $recovered = '0.0000';
        foreach ($recoveries as $recovery) {
            $recovered = bcadd($recovered, $recovery->amount, 4);
            $revision = max($revision, $recovery->revision);
        }
        $netPaid = bcsub($paid, $recovered, 4);
        abort_if(bccomp($netPaid, '0', 4) < 0, 409, 'La recuperacion acumulada requiere revision.');
        abort_if(bccomp($due, '0', 4) < 0, 409, 'El saldo del documento requiere revision.');

        return ['paid' => $paid, 'recovered' => $recovered, 'net_paid' => $netPaid, 'credited' => $credited, 'adjusted_amount' => $adjusted, 'due' => $due, 'revision' => $revision, 'status' => bccomp($due, '0', 4) === 0 ? (bccomp($credited, '0', 4) > 0 ? 'settled' : 'paid') : (bccomp($paid, '0', 4) > 0 ? 'partial' : 'unpaid')];
    }
}
