<?php

namespace App\Domains\Cash;

use App\Models\Payment;
use Illuminate\Support\Collection;

final class CashPaymentSummary
{
    public function read(Collection $payments, Collection $refunds): array
    {
        $applied = $payments->reduce(fn ($sum, $p) => bcadd($sum, $p->amount, 4), '0.0000');
        $returned = $refunds->reduce(fn ($sum, $r) => bcadd($sum, $r->amount, 4), '0.0000');
        $result = ['applied' => $applied, 'refunded' => $returned, 'net' => bcsub($applied, $returned, 4), 'payment_count' => $payments->count(), 'sale_count' => $payments->pluck('sale_id')->unique()->count()];
        $categories = ['partial' => ['payment_count' => 0, 'sale_count' => 0, 'amount' => '0.0000'], 'mixed' => ['payment_count' => 0, 'sale_count' => 0, 'amount' => '0.0000']];
        if ($payments->isEmpty()) {
            return [...$result, 'classification_basis' => 'original_payment_sequence', ...$categories];
        }
        // Solo el prefijo de pagos existente al registrarse cada cobro; los abonos futuros
        // no reclasifican cobros de una caja anterior. No deduce estados historicos de venta.
        $history = Payment::whereIn('sale_id', $payments->pluck('sale_id')->unique())->where('id', '<=', $payments->max('id'))->orderBy('id')->limit(50001)->get(['id', 'sale_id', 'amount', 'method', 'method_kind']);
        abort_if($history->count() > 50000, 422, 'El historial previo supera 50000 pagos; requiere una consulta acotada.');
        $selected = $payments->keyBy('id');
        $paid = [];
        $methods = [];
        $sales = ['partial' => [], 'mixed' => []];
        foreach ($history as $payment) {
            $id = $payment->sale_id;
            $paid[$id] = bcadd($paid[$id] ?? '0', $payment->amount, 4);
            $method = json_encode([$payment->method, $payment->method_kind], JSON_THROW_ON_ERROR);
            $methods[$id][$method] = true;
            if (! isset($selected[$payment->id])) {
                continue;
            }
            $total = $selected[$payment->id]->sale->total;
            abort_unless($total !== null && bccomp($paid[$id], $total, 4) <= 0, 409, 'Revisa el total original y sus pagos registrados.');
            foreach (['partial' => bccomp($paid[$id], $total, 4) < 0, 'mixed' => count($methods[$id]) > 1] as $category => $matches) {
                if ($matches) {
                    $categories[$category]['payment_count']++;
                    $categories[$category]['amount'] = bcadd($categories[$category]['amount'], $payment->amount, 4);
                    $sales[$category][$id] = true;
                }
            }
        }
        foreach ($sales as $category => $ids) {
            $categories[$category]['sale_count'] = count($ids);
        }

        return [...$result, 'classification_basis' => 'original_payment_sequence', ...$categories];
    }
}
