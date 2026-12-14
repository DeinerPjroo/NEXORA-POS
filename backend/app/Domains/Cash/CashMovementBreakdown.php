<?php

namespace App\Domains\Cash;

use App\Models\CashSession;
use App\Models\CourierCashTransfer;
use App\Models\CourierSettlement;
use Illuminate\Support\Collection;

final class CashMovementBreakdown
{
    // Dentro del snapshot de CashSettlement; nunca clasifica por el motivo escrito.
    public function read(CashSession $session, Collection $movements, Collection $payments, Collection $refunds): array
    {
        $links = [];
        $attach = function ($rows, string $category, string $direction) use (&$links) {
            foreach ($rows as $row) {
                if ($row->cash_movement_id === null) {
                    continue;
                }
                abort_if(isset($links[$row->cash_movement_id]), 409, 'Un movimiento de caja tiene mas de un origen financiero.');
                $links[$row->cash_movement_id] = ['category' => $category, 'direction' => $direction, 'amount' => $row->amount];
            }
        };
        $settlements = CourierSettlement::where('cash_session_id', $session->id)->limit(20001)->get();
        $transfers = CourierCashTransfer::where('cash_session_id', $session->id)->limit(20001)->get();
        abort_if($settlements->count() > 20000 || $transfers->count() > 20000, 422, 'La sesion supera 20000 movimientos de reparto por tipo.');
        abort_if($transfers->contains(fn ($row) => ! in_array($row->kind, ['advance', 'return'], true)), 409, 'Tipo de transferencia de reparto no reconocido.');
        $attach($payments, 'sale_collections', 'income');
        $attach($refunds, 'sale_refunds', 'expense');
        $attach($settlements, 'courier_remittances', 'income');
        $attach($transfers->where('kind', 'advance'), 'courier_advances', 'expense');
        $attach($transfers->where('kind', 'return'), 'courier_returns', 'income');
        $result = [];
        foreach ($movements as $movement) {
            $link = $links[$movement->id] ?? null;
            abort_unless(in_array($movement->type, ['income', 'expense'], true), 409, 'Tipo de movimiento de caja no reconocido.');
            if ($link) {
                abort_unless($link['direction'] === $movement->type && bccomp($link['amount'], $movement->amount, 4) === 0, 409, 'El movimiento de caja no coincide con su origen financiero.');
                unset($links[$movement->id]);
            }
            $key = $link['category'] ?? ($movement->type === 'income' ? 'other_income' : 'other_expense');
            $result[$key] ??= ['category' => $key, 'direction' => $movement->type, 'amount' => '0.0000', 'count' => 0];
            $result[$key]['amount'] = bcadd($result[$key]['amount'], $movement->amount, 4);
            $result[$key]['count']++;
        }
        abort_if($links !== [], 409, 'Faltan movimientos vinculados en el libro de caja.');

        return array_values($result);
    }
}
