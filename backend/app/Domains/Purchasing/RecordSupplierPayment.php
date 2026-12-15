<?php

namespace App\Domains\Purchasing;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Operations\Money;
use App\Domains\Sales\CashLedger;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\PaymentMethod;
use App\Models\SupplierPayable;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class RecordSupplierPayment
{
    public static function authorizeRead(): void
    {
        foreach (['purchases.view', 'catalog.costs', 'payables.view'] as $permission) {
            Gate::authorize($permission);
        }
    }

    public static function authorizePay(): void
    {
        self::authorizeRead();
        Gate::authorize('payables.pay');
    }

    public function execute(User $actor, SupplierPayable $payable, array $data): SupplierPayment
    {
        self::authorizePay();
        $payable = SupplierPayable::findOrFail($payable->id);
        $method = PaymentMethod::findOrFail($data['payment_method_id']);
        if ($method->kind === 'cash') {
            Gate::authorize('cash.view');
            Gate::authorize('cash.movements');
            CashSession::findOrFail($data['cash_session_id'] ?? 0);
        }

        return app(IdempotentOperation::class)->run($actor, 'supplier.payment.'.$payable->id, $data, SupplierPayment::class, function ($data) use ($actor, $payable) {
            $payable = SupplierPayable::whereKey($payable->id)->lockForUpdate()->firstOrFail();
            abort_unless(Branch::findOrFail($payable->branch_id)->is_active, 409, 'La sucursal esta inactiva.');
            $balance = app(SupplierPayableBalance::class)->calculate($payable);
            abort_unless($balance['revision'] === (int) $data['revision'] && bccomp($balance['due'], $data['expected_due'], 4) === 0, 409, 'El saldo cambio. Actualiza el documento antes de pagar.');
            $company = $actor->tenant()->firstOrFail();
            abort_unless($company->currency === $payable->currency && $data['currency'] === $payable->currency, 409, 'La moneda de pago cambio.');
            $amount = Money::bounded($data['amount']);
            abort_unless(bccomp($amount, '0', 4) > 0 && bccomp($amount, bcadd($amount, '0', 2), 4) === 0 && bccomp($amount, $balance['due'], 4) <= 0, 422, 'El abono debe tener centavos exactos y no superar el saldo pendiente.');
            abort_unless(filter_var($data['confirmed_payment'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma que realizaste el pago al proveedor.');
            $method = PaymentMethod::whereKey($data['payment_method_id'])->lockForUpdate()->firstOrFail();
            abort_unless($method->is_active && $method->revision === (int) $data['method_revision'] && in_array($method->kind, ['cash', 'non_cash'], true), 409, 'El metodo de pago cambio o esta inactivo.');
            $reference = isset($data['reference']) ? trim($data['reference']) : null;
            $movement = null;
            $session = null;
            if ($method->kind === 'cash') {
                Gate::authorize('cash.view');
                Gate::authorize('cash.movements');
                abort_unless(isset($data['cash_session_id'], $data['cash_revision']), 422, 'Selecciona una caja abierta.');
                $movement = app(CashLedger::class)->record($actor, $data, $payable->branch_id, $payable->currency, $amount, 'expense', mb_substr('Pago a proveedor · Documento #'.$payable->id.': '.$data['reason'], 0, 300), ['kind' => 'supplier_payable', 'resource_id' => $payable->id, 'mode' => 'supplier_pay']);
                $session = $movement->cash_session_id;
            } else {
                abort_unless($reference !== null && $reference !== '', 422, 'Indica la referencia del pago no efectivo.');
                abort_if(isset($data['cash_session_id']) || isset($data['cash_revision']), 422, 'Un pago no efectivo no retira dinero de caja.');
            }
            $payment = SupplierPayment::create(['branch_id' => $payable->branch_id, 'supplier_payable_id' => $payable->id, 'actor_id' => $actor->id, 'payment_method_id' => $method->id, 'method_name' => $method->name, 'method_kind' => $method->kind, 'method_revision' => $method->revision, 'cash_session_id' => $session, 'cash_movement_id' => $movement?->id, 'revision' => $balance['revision'] + 1, 'currency' => $payable->currency, 'amount' => $amount, 'balance_after' => bcsub($balance['due'], $amount, 4), 'reference' => $reference, 'reason' => $data['reason'], 'confirmed_payment' => true, 'created_at' => now()]);
            Audit::record('supplier.payment.recorded', 'Se registro un pago confirmado por el operador al proveedor.', $actor, ['supplier_payable_id' => $payable->id, 'supplier_payment_id' => $payment->id, 'cash_movement_id' => $movement?->id, 'reason' => $data['reason']]);

            return $payment;
        });
    }
}
