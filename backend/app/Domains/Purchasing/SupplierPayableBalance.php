<?php

namespace App\Domains\Purchasing;

use App\Models\SupplierPayable;
use App\Models\SupplierPayment;
use Illuminate\Support\Collection;

final class SupplierPayableBalance
{
    public function calculate(SupplierPayable $payable): array
    {
        return $this->fromPayments($payable, SupplierPayment::where('supplier_payable_id', $payable->id)->orderBy('revision')->get(['amount', 'revision']));
    }

    public function calculateMany(Collection $payables): array
    {
        $payments = SupplierPayment::whereIn('supplier_payable_id', $payables->modelKeys())->orderBy('revision')->limit(50001)->get(['supplier_payable_id', 'amount', 'revision']);
        abort_if($payments->count() > 50000, 422, 'La consulta supera 50000 pagos. Acota la sucursal o los vencimientos.');
        $groups = $payments->groupBy('supplier_payable_id');

        return $payables->mapWithKeys(fn ($payable) => [$payable->id => $this->fromPayments($payable, $groups->get($payable->id, collect()))])->all();
    }

    private function fromPayments(SupplierPayable $payable, Collection $payments): array
    {
        $paid = '0.0000';
        $revision = $payable->revision;
        foreach ($payments as $payment) {
            $paid = bcadd($paid, $payment->amount, 4);
            $revision = max($revision, $payment->revision);
        }
        $due = bcsub($payable->amount, $paid, 4);
        abort_if(bccomp($due, '0', 4) < 0, 409, 'El saldo del documento requiere revision.');

        return ['paid' => $paid, 'due' => $due, 'revision' => $revision, 'status' => bccomp($due, '0', 4) === 0 ? 'paid' : (bccomp($paid, '0', 4) > 0 ? 'partial' : 'unpaid')];
    }
}
