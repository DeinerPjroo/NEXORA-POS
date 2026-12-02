<?php

namespace App\Domains\Purchasing;

use App\Models\SupplierPayable;
use App\Models\SupplierPayment;

final class SupplierPayableBalance
{
    public function calculate(SupplierPayable $payable): array
    {
        $paid = '0.0000';
        $revision = $payable->revision;
        foreach (SupplierPayment::where('supplier_payable_id', $payable->id)->orderBy('revision')->get(['amount', 'revision']) as $payment) {
            $paid = bcadd($paid, $payment->amount, 4);
            $revision = max($revision, $payment->revision);
        }
        $due = bcsub($payable->amount, $paid, 4);
        abort_if(bccomp($due, '0', 4) < 0, 409, 'El saldo del documento requiere revision.');

        return ['paid' => $paid, 'due' => $due, 'revision' => $revision, 'status' => bccomp($due, '0', 4) === 0 ? 'paid' : (bccomp($paid, '0', 4) > 0 ? 'partial' : 'unpaid')];
    }
}
