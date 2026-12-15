<?php

namespace App\Domains\Sales;

use App\Domains\Cash\CashPaymentSummary;
use App\Domains\Cloud\CloudEntitlements;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

final class PaymentReportData
{
    // El controlador conserva un snapshot transaccional de lectura.
    public function read(User $actor, array $data): array
    {
        Gate::authorize('payments.reports.view');
        CloudEntitlements::assertModules($actor->tenant_id, ['analytics']);
        abort_unless(! empty($data['from']) && ! empty($data['to']), 422, 'Indica desde y hasta para consultar el periodo.');
        $company = $actor->tenant()->firstOrFail();
        $timezone = $company->timezone;
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $timezone);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $timezone);
        abort_unless($from->diffInDays($to) <= 365, 422, 'El reporte admite hasta 366 dias.');
        $query = app(PaymentHistory::class)->query($actor, $data);
        $preflight = (clone $query)->setEagerLoads([])->withCount('refunds')->limit(5001)->get(['id']);
        abort_if($preflight->count() > 5000 || $preflight->sum('refunds_count') > 50000, 422, 'El filtro supera 5000 pagos o 50000 devoluciones. Reduce el periodo o los filtros.');
        $payments = $query->limit(5000)->get();
        $summary = app(PaymentHistory::class)->summarize($payments);

        $patternRows = [];
        foreach ($payments->groupBy(fn ($payment) => $payment->sale->currency) as $currency => $bucket) {
            $patterns = app(CashPaymentSummary::class)->read($bucket, collect());
            foreach (['partial' => 'No completaban el total original', 'mixed' => 'Con otro metodo ya registrado'] as $kind => $label) {
                $patternRows[] = [$currency, $label, (string) $patterns[$kind]['payment_count'], (string) $patterns[$kind]['sale_count'], $patterns[$kind]['amount']];
            }
        }
        $patterns = ['title' => 'Abonos y metodos previos del periodo (subconjuntos no sumables)', 'columns' => ['Moneda', 'Criterio al registrar el cobro', 'Pagos', 'Ventas distintas en el subconjunto', 'Importe aplicado del subconjunto'], 'rows' => $patternRows];

        return compact('company', 'timezone', 'payments', 'summary', 'patterns');
    }
}
