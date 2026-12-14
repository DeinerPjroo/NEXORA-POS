<?php

namespace App\Domains\Sales;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\IdempotencyRecord;
use App\Models\Payment;
use App\Models\PaymentReview;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Ramsey\Uuid\Uuid;

final class ReviewPaymentBatch
{
    public function execute(User $actor, array $data): Collection
    {
        Gate::authorize('sales.view');
        Gate::authorize('sales.reconcile');
        abort_unless(count($data['lines']) >= 2 && count($data['lines']) <= 20 && count(array_unique(array_column($data['lines'], 'payment_id'))) === count($data['lines']), 422, 'Selecciona entre 2 y 20 pagos distintos.');
        // Tambien en replay: no devolver revisiones de una sede cuyo acceso fue revocado.
        $payments = Payment::with('sale:id,tenant_id,branch_id,currency')->whereIn('id', array_column($data['lines'], 'payment_id'))->get()->keyBy('id');
        abort_unless($payments->count() === count($data['lines']), 404);
        $first = $payments->first();
        foreach ($payments as $payment) {
            abort_unless($payment->method_kind === 'non_cash' && $payment->branch_id === $first->branch_id && $payment->sale->currency === $first->sale->currency, 422, 'Selecciona pagos no efectivos de la misma sucursal y moneda.');
        }
        $key = $data['idempotency_key'];
        $childKey = fn ($id) => Uuid::uuid5(Uuid::NAMESPACE_URL, 'nexora-payment-review-batch:'.$key.':'.$id)->toString();
        // El recibo existente ancla el lote en su primera revision y vincula el DTO completo.
        // Todos los hijos y sus recibos/auditorias comparten la transaccion del Tenant lock.
        app(IdempotentOperation::class)->run($actor, 'payment.review.batch', $data, PaymentReview::class, function ($command) use ($actor, $payments, $childKey) {
            abort_if(IdempotencyRecord::whereIn('key', array_map($childKey, array_column($command['lines'], 'payment_id')))->exists(), 409, 'Una clave interna del lote ya pertenece a otra operacion.');
            $reviews = collect();
            foreach ($command['lines'] as $line) {
                $reviews->push(app(ReviewPayment::class)->execute($actor, $payments[$line['payment_id']], ['idempotency_key' => $childKey($line['payment_id']), 'sale_revision' => $line['sale_revision'], 'review_revision' => $line['review_revision'], 'expected_net_amount' => $line['expected_net_amount'], 'observed_amount' => $line['observed_amount'], 'status' => 'matched', 'reference' => $command['reference'], 'review_confirmed' => $command['review_confirmed']]));
            }
            Audit::record('payment.review.batch_recorded', 'Se registraron revisiones individuales iguales al soporte en una sola transaccion.', $actor, ['review_ids' => $reviews->pluck('id')->all(), 'payment_ids' => $reviews->pluck('payment_id')->all()]);

            return $reviews->first();
        });
        $ids = IdempotencyRecord::whereIn('key', array_map($childKey, array_column($data['lines'], 'payment_id')))->where('resource_type', PaymentReview::class)->pluck('resource_id');
        $reviews = PaymentReview::whereIn('id', $ids)->orderBy('id')->get();
        abort_unless($reviews->count() === count($data['lines']), 409, 'No se pudo recuperar el lote completo.');

        return $reviews;
    }
}
