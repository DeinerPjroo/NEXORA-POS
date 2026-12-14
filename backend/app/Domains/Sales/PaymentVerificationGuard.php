<?php

namespace App\Domains\Sales;

use App\Models\PaymentVerificationRequest;
use App\Models\Sale;

final class PaymentVerificationGuard
{
    // Caller holds the Tenant lock. Holds reserve authorization only, never money.
    public static function assertAvailable(Sale $sale, array $lines, ?PaymentVerificationRequest $own = null): void
    {
        $reserved = self::reservations($sale->order_id, $own);
        TipAllocation::assertPayments($sale, $lines, $reserved);
        $pending = $reserved['requests'];
        abort_if($pending->contains(fn ($r) => $r->source_mode === 'collect') || (! $sale->exists && $pending->isNotEmpty()), 409, 'Este pedido tiene una solicitud inicial pendiente. Apruebala o cancelala.');
        $balance = bcsub(app(SaleBalance::class)->amounts($sale)['balance_due'], $reserved['amount'], 4);
        $accounts = collect(app(SplitAccounts::class)->balances($sale))->keyBy('id')->map(fn ($a) => $a['balance_due'])->all();
        foreach ($reserved['accounts'] as $id => $amount) {
            $accounts[$id] = bcsub($accounts[$id] ?? '0', $amount, 4);
        }
        $proofs = $reserved['evidence_ids'];
        foreach ($lines as $line) {
            $balance = bcsub($balance, $line['amount'], 4);
            abort_if(isset($line['evidence_id']) && in_array((int) $line['evidence_id'], $proofs, true), 409, 'El comprobante ya pertenece a una solicitud pendiente.');
            if (isset($line['account_id'])) {
                $accounts[$line['account_id']] = bcsub($accounts[$line['account_id']] ?? '0', $line['amount'], 4);
                abort_if(bccomp($accounts[$line['account_id']], '0', 4) < 0, 409, 'La cuenta tiene importes pendientes de verificacion.');
            }
        }
        abort_if(bccomp($balance, '0', 4) < 0, 409, 'El importe supera el saldo libre de solicitudes pendientes.');
    }

    // Read-only projection of the same holds enforced by payment recording.
    public static function reservations(int $orderId, ?PaymentVerificationRequest $own = null): array
    {
        $pending = PaymentVerificationRequest::where('order_id', $orderId)->where('status', 'pending')->when($own, fn ($q) => $q->whereKeyNot($own->id))->limit(501)->get();
        abort_if($pending->count() > 500, 409, 'Demasiadas solicitudes pendientes; revisalas antes de continuar.');
        $amount = '0.0000';
        $tip = '0.0000';
        $accounts = [];
        $evidence = [];
        foreach ($pending as $request) {
            $amount = bcadd($amount, $request->amount, 4);
            foreach ($request->summary['lines'] as $line) {
                $tip = bcadd($tip, $line['tip_allocation_amount'] ?? '0', 4);
                if (isset($line['account_id'])) {
                    $accounts[(int) $line['account_id']] = bcadd($accounts[(int) $line['account_id']] ?? '0', $line['amount'], 4);
                }
                if (isset($line['evidence_id'])) {
                    $evidence[] = (int) $line['evidence_id'];
                }
            }
        }

        return ['requests' => $pending, 'amount' => $amount, 'tip' => $tip, 'accounts' => $accounts, 'evidence_ids' => $evidence];
    }

    public static function assertCommand(PaymentVerificationRequest $request, Sale $sale, array $session, array $lines): void
    {
        $current = PaymentVerificationRequest::lockForUpdate()->findOrFail($request->id);
        abort_unless($current->status === 'pending' && $current->revision === $request->revision && $current->order_id === $sale->order_id && $current->branch_id === $sale->branch_id && $current->currency === $sale->currency && $current->cash_session_id === (int) $session['cash_session_id'], 409, 'La solicitud cambio o pertenece a otra operacion.');
        $expected = $current->summary['lines'];
        abort_unless(count($expected) === count($lines), 409);
        foreach ($lines as $i => $line) {
            abort_unless(($expected[$i]['tip_allocation_amount'] ?? null) === ($line['tip_allocation_amount'] ?? null), 409, 'El desglose de propina cambio.');
            foreach (['amount', 'received_amount'] as $key) {
                abort_unless(bccomp($expected[$i][$key], $line[$key], 4) === 0, 409);
            }
            foreach (['payment_method_id', 'method_revision', 'instrument_id', 'instrument_revision', 'evidence_id'] as $key) {
                abort_unless(($expected[$i][$key] ?? null) === (isset($line[$key]) ? (int) $line[$key] : null), 409);
            }
            abort_unless(($expected[$i]['reference'] ?? null) === ($line['reference'] ?? null), 409);
            if ($current->source_mode === 'add') {
                abort_unless(($expected[$i]['account_id'] ?? null) === (isset($line['account_id']) ? (int) $line['account_id'] : null), 409);
            }
        }
    }
}
