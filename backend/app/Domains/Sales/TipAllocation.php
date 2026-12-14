<?php

namespace App\Domains\Sales;

use App\Models\Sale;

final class TipAllocation
{
    public static function value(array $line, bool $enabled): ?string
    {
        if (! $enabled) {
            abort_if(array_key_exists('tip_allocation_amount', $line), 422, 'Esta cuenta no tiene desglose explicito de propinas.');

            return null;
        }
        $value = $line['tip_allocation_amount'] ?? null;
        abort_unless(is_string($value) && preg_match('/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,4})?$/D', $value), 422, 'Indica la propina incluida en cada pago o devolucion, incluso si es cero.');
        abort_unless(bccomp($value, $line['amount'], 4) <= 0, 422, 'La propina incluida no puede superar el importe del movimiento.');

        return bcadd($value, '0', 4);
    }

    // El llamador conserva el Tenant lock. Devolver dinero no repone el cupo original de propina.
    public static function assertPayments(Sale $sale, array $lines, array $reserved = []): void
    {
        if (! $sale->tip_allocation_enabled) {
            foreach ($lines as $line) {
                self::value($line, false);
            }

            return;
        }
        $tip = $reserved['tip'] ?? '0.0000';
        $principal = bcsub($reserved['amount'] ?? '0', $tip, 4);
        foreach ($sale->payments as $payment) {
            abort_if($payment->tip_allocation_amount === null, 409, 'Falta el desglose original de un pago; no se puede inferir.');
            $tip = bcadd($tip, $payment->tip_allocation_amount, 4);
            $principal = bcadd($principal, bcsub($payment->amount, $payment->tip_allocation_amount, 4), 4);
        }
        foreach ($lines as $line) {
            $value = self::value($line, true);
            $tip = bcadd($tip, $value, 4);
            $principal = bcadd($principal, bcsub($line['amount'], $value, 4), 4);
        }
        abort_unless(bccomp($tip, $sale->tip_amount, 4) <= 0 && bccomp($principal, bcsub($sale->total, $sale->tip_amount, 4), 4) <= 0, 409, 'El reparto entre propina y resto supera lo disponible, incluidos pagos pendientes de verificar.');
    }
}
