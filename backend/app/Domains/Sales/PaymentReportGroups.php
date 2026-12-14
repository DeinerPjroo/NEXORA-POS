<?php

namespace App\Domains\Sales;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final class PaymentReportGroups
{
    public function section(User $actor, Collection $payments, string $by): array
    {
        $names = collect();
        if ($by === 'employee') {
            Gate::authorize('team.view');
            $names = User::where('tenant_id', $actor->tenant_id)->whereIn('id', $payments->pluck('actor_id')->unique())->pluck('name', 'id');
        }
        $groups = [];
        foreach ($payments as $payment) {
            $snapshot = PaymentReconciliationContext::instrument($payment->instrument_snapshot);
            [$identity, $label] = match ($by) {
                'method' => [[$payment->payment_method_id, $payment->method, $payment->method_name, $payment->method_kind], $payment->method_name ?? $payment->method],
                'instrument' => [$snapshot, $snapshot === null ? 'Sin instrumento registrado' : trim(($snapshot['name'] ?? '').' '.($snapshot['identifier_hint'] ?? '').' '.($snapshot['device_identifier'] ?? ''))],
                'branch' => [[$payment->branch_id, $payment->sale->branch_name], $payment->sale->branch_name],
                'employee' => [$payment->actor_id, '#'.$payment->actor_id.' · '.($names[$payment->actor_id] ?? 'Nombre no disponible').' (nombre actual)'],
                'channel' => [$payment->sale->order?->channel, ['dine_in' => 'Mesa', 'takeaway' => 'Recogida', 'delivery' => 'Domicilio'][$payment->sale->order?->channel] ?? 'Canal no disponible'],
            };
            $key = json_encode([$identity, $payment->sale->currency], JSON_THROW_ON_ERROR);
            $groups[$key] ??= ['label' => $label, 'currency' => $payment->sale->currency, 'count' => 0, 'sales' => [], 'applied' => '0.0000', 'refunded' => '0.0000', 'net' => '0.0000'];
            $groups[$key]['count']++;
            $groups[$key]['sales'][$payment->sale_id] = true;
            $amounts = app(PaymentBalance::class)->amounts($payment);
            foreach (['applied' => 'applied_amount', 'refunded' => 'refunded_amount', 'net' => 'net_paid_amount'] as $target => $source) {
                $groups[$key][$target] = bcadd($groups[$key][$target], $amounts[$source], 4);
            }
        }
        $labels = ['method' => 'Metodo historico', 'instrument' => 'Instrumento historico', 'branch' => 'Sucursal historica', 'employee' => 'Usuario del pago (nombre actual)', 'channel' => 'Canal del pedido consultado'];

        return ['title' => 'Cobros agrupados · '.$labels[$by], 'columns' => [$labels[$by], 'Moneda', 'Pagos', 'Ventas distintas en el grupo', 'Aplicado', 'Devuelto acumulado', 'Neto'], 'rows' => array_values(array_map(fn ($group) => [$group['label'], $group['currency'], (string) $group['count'], (string) count($group['sales']), $group['applied'], $group['refunded'], $group['net']], $groups))];
    }
}
