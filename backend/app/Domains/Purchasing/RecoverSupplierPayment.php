<?php

namespace App\Domains\Purchasing;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Operations\Money;
use App\Domains\Sales\CashLedger;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\SupplierPayable;
use App\Models\SupplierPayment;
use App\Models\SupplierRecovery;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class RecoverSupplierPayment
{
    public static function authorize(): void
    {
        RecordSupplierPayment::authorizeRead();
        Gate::authorize('payables.recover');
    }

    public function execute(User $actor, SupplierPayment $payment, array $data): SupplierRecovery
    {
        self::authorize();
        $payment = SupplierPayment::findOrFail($payment->id);
        if ($payment->method_kind === 'cash') {
            Gate::authorize('cash.view');
            Gate::authorize('cash.movements');
            CashSession::findOrFail($data['cash_session_id'] ?? 0);
        }

        return app(IdempotentOperation::class)->run($actor, 'supplier.recover.'.$payment->id, $data, SupplierRecovery::class, function ($data) use ($actor, $payment) {
            $payable = SupplierPayable::whereKey($payment->supplier_payable_id)->lockForUpdate()->firstOrFail();
            $payment = SupplierPayment::whereKey($payment->id)->where('supplier_payable_id', $payable->id)->lockForUpdate()->firstOrFail();
            abort_unless(Branch::findOrFail($payable->branch_id)->is_active, 409, 'La sucursal esta inactiva.');
            $balance = app(SupplierPayableBalance::class)->calculate($payable);
            $remaining = app(SupplierPayableBalance::class)->paymentBalance($payment);
            abort_unless($balance['revision'] === (int) $data['revision'] && bccomp($balance['due'], $data['expected_due'], 4) === 0 && bccomp($remaining['recoverable'], $data['expected_recoverable'], 4) === 0, 409, 'El documento o el remanente del pago cambio. Actualiza antes de recuperar.');
            abort_unless($actor->tenant()->firstOrFail()->currency === $payable->currency && $data['currency'] === $payable->currency, 409, 'La moneda de recuperacion cambio.');
            $amount = Money::bounded($data['amount']);
            abort_unless(bccomp($amount, '0', 4) > 0 && bccomp($amount, bcadd($amount, '0', 2), 4) === 0 && bccomp($amount, $remaining['recoverable'], 4) <= 0, 422, 'La recuperacion debe tener centavos exactos y no superar lo pagado aun no recuperado.');
            abort_unless(filter_var($data['confirmed_received'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma que recibiste realmente el dinero del proveedor.');
            $reference = isset($data['reference']) ? trim($data['reference']) : null;
            $movement = null;
            if ($payment->method_kind === 'cash') {
                Gate::authorize('cash.view');
                Gate::authorize('cash.movements');
                abort_unless(isset($data['cash_session_id'], $data['cash_revision']), 422, 'Selecciona la caja que recibio el efectivo.');
                $movement = app(CashLedger::class)->record($actor, $data, $payable->branch_id, $payable->currency, $amount, 'income', mb_substr('Recuperacion de pago a proveedor #'.$payment->id.': '.$data['reason'], 0, 300), ['kind' => 'supplier_payment', 'resource_id' => $payment->id, 'mode' => 'supplier_recover']);
            } else {
                abort_unless($payment->method_kind === 'non_cash' && $reference !== null && $reference !== '', 422, 'Indica la referencia de la recuperacion no efectiva.');
                abort_if(isset($data['cash_session_id']) || isset($data['cash_revision']), 422, 'La recuperacion no efectiva no ingresa efectivo a caja.');
            }
            $recovery = SupplierRecovery::create(['branch_id' => $payable->branch_id, 'supplier_payable_id' => $payable->id, 'supplier_payment_id' => $payment->id, 'actor_id' => $actor->id, 'payment_method_id' => $payment->payment_method_id, 'method_name' => $payment->method_name, 'method_kind' => $payment->method_kind, 'method_revision' => $payment->method_revision, 'cash_session_id' => $movement?->cash_session_id, 'cash_movement_id' => $movement?->id, 'revision' => $balance['revision'] + 1, 'currency' => $payable->currency, 'amount' => $amount, 'recoverable_after' => bcsub($remaining['recoverable'], $amount, 4), 'reference' => $reference, 'reason' => $data['reason'], 'confirmed_received' => true, 'created_at' => now()]);
            Audit::record('supplier.payment.recovered', 'Se confirmo recuperacion real de dinero sin reabrir deuda ni modificar el pago original.', $actor, ['supplier_payable_id' => $payable->id, 'supplier_payment_id' => $payment->id, 'supplier_recovery_id' => $recovery->id, 'cash_movement_id' => $movement?->id, 'reason' => $data['reason']]);

            return $recovery;
        });
    }
}
