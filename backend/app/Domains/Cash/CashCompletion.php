<?php

namespace App\Domains\Cash;

use App\Domains\Cloud\CommercialServiceContext;
use App\Domains\Purchasing\RecordSupplierPayment;
use App\Domains\Purchasing\RecoverSupplierPayment;
use App\Domains\Purchasing\SupplierPayableBalance;
use App\Domains\Sales\SaleBalance;
use App\Models\CashSession;
use App\Models\Order;
use App\Models\Sale;
use App\Models\SupplierPayable;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class CashCompletion
{
    // Called only under the shared Tenant lock. A client flag never grants a general cash opening.
    public static function authorize(User $actor, int $branch, string $currency, array $data): ?array
    {
        abort_if(count(array_filter(['completion_order_id', 'completion_payable_id', 'completion_custody_id', 'completion_payment_id'], fn ($key) => isset($data[$key]))) > 1, 422, 'Selecciona una sola obligacion.');
        if (isset($data['completion_payment_id'])) {
            RecoverSupplierPayment::authorize();
            Gate::authorize('cash.view');
            Gate::authorize('cash.movements');
            $payment = SupplierPayment::where('branch_id', $branch)->lockForUpdate()->findOrFail($data['completion_payment_id']);
            $payable = SupplierPayable::where('branch_id', $branch)->lockForUpdate()->findOrFail($payment->supplier_payable_id);
            $balances = app(SupplierPayableBalance::class);
            $balance = $balances->calculate($payable);
            $remaining = $balances->paymentBalance($payment);
            abort_unless($payment->method_kind === 'cash' && $payment->currency === $currency && $payable->currency === $currency, 409, 'Selecciona un pago en efectivo de esta moneda.');
            abort_unless($balance['revision'] === (int) $data['completion_payment_revision'] && bccomp($remaining['recoverable'], $data['completion_expected_recoverable'], 4) === 0, 409, 'El pago o su remanente cambiaron. Actualiza antes de abrir.');
            abort_unless($data['completion_mode'] === 'supplier_recover' && bccomp($remaining['recoverable'], '0', 4) > 0, 409, 'El pago no tiene remanente recuperable.');
            abort_unless(filter_var($data['completion_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN), 422, 'Confirma el uso exclusivo para este pago.');

            return ['schema_version' => 2, 'kind' => 'supplier_payment', 'resource_id' => $payment->id, 'mode' => 'supplier_recover', 'revision' => $balance['revision'], 'expected_recoverable' => $remaining['recoverable'], 'reason' => $data['completion_reason'], 'authorized_by' => $actor->id, 'authorized_at' => now()->toISOString()];
        }
        if (isset($data['completion_custody_id'])) {
            return CustodyCompletion::authorize($actor, $branch, $currency, $data);
        }
        if (isset($data['completion_payable_id'])) {
            RecordSupplierPayment::authorizePay();
            Gate::authorize('cash.movements');
            $payable = SupplierPayable::where('branch_id', $branch)->lockForUpdate()->findOrFail($data['completion_payable_id']);
            $balance = app(SupplierPayableBalance::class)->calculate($payable);
            abort_unless($payable->currency === $currency && $balance['revision'] === (int) $data['completion_payable_revision'] && bccomp($balance['due'], $data['completion_expected_due'], 4) === 0, 409, 'El documento o su saldo cambiaron. Actualiza antes de abrir.');
            abort_unless($data['completion_mode'] === 'supplier_pay' && bccomp($balance['due'], '0', 4) > 0, 409, 'El documento no tiene saldo pendiente.');
            abort_unless(filter_var($data['completion_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN), 422, 'Confirma el uso exclusivo para este documento.');

            return ['schema_version' => 2, 'kind' => 'supplier_payable', 'resource_id' => $payable->id, 'mode' => 'supplier_pay', 'revision' => $balance['revision'], 'expected_due' => $balance['due'], 'reason' => $data['completion_reason'], 'authorized_by' => $actor->id, 'authorized_at' => now()->toISOString()];
        }
        if (! isset($data['completion_order_id'])) {
            return null;
        }
        Gate::authorize('orders.view');
        Gate::authorize('sales.view');
        Gate::authorize($data['completion_mode'] === 'refund' ? 'sales.refund' : 'sales.collect');
        $order = Order::where('branch_id', $branch)->lockForUpdate()->findOrFail($data['completion_order_id']);
        abort_unless($order->currency === $currency && $order->revision === (int) $data['completion_order_revision'], 409, 'El pedido o su moneda cambiaron. Actualiza antes de abrir la caja.');
        abort_unless(CommercialServiceContext::permits($order->commercial_context, 'cash'), 403, 'El pedido no conserva un derecho previo de Caja.');
        $sale = Sale::where('order_id', $order->id)->lockForUpdate()->first();
        if ($sale) {
            abort_unless(isset($data['completion_sale_revision']) && $sale->revision === (int) $data['completion_sale_revision'], 409, 'La venta cambio. Actualiza sus saldos antes de abrir la caja.');
            $amounts = app(SaleBalance::class)->amounts($sale->load('payments', 'refunds'));
            $eligible = $sale->status !== 'refunded' && ($data['completion_mode'] === 'settle' ? bccomp($amounts['balance_due'], '0', 4) > 0 : (bccomp($amounts['net_paid_amount'], '0', 4) > 0 || bccomp($amounts['balance_due'], '0', 4) > 0));
        } else {
            abort_if(isset($data['completion_sale_revision']), 409, 'El pedido aun no tiene venta. Actualiza su informacion.');
            $eligible = $data['completion_mode'] === 'settle' && $order->status !== 'cancelled' && $order->items()->exists();
        }
        abort_unless($eligible, 409, 'La cuenta no tiene una obligacion pendiente para esta operacion.');
        abort_unless(filter_var($data['completion_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN), 422, 'Confirma el uso exclusivo para esta cuenta.');

        return ['schema_version' => 1, 'mode' => $data['completion_mode'], 'order_revision' => $order->revision, 'sale_revision' => $sale?->revision, 'reason' => $data['completion_reason'], 'authorized_by' => $actor->id, 'authorized_at' => now()->toISOString()];
    }

    // Source is a separate internal argument supplied by the sales kernel, never request data.
    public static function assertSource(CashSession $session, ?array $source): void
    {
        if ($session->completion_order_id === null && $session->completion_context === null) {
            return;
        }
        if (($session->completion_context['schema_version'] ?? null) === 2) {
            $context = $session->completion_context;
            $allowed = ['supplier_payable' => 'supplier_pay', 'supplier_payment' => 'supplier_recover', 'courier_funds' => 'courier_return', 'courier_collection' => 'courier_settle'];
            abort_unless(isset($allowed[$context['kind'] ?? '']) && $source !== null && ($source['kind'] ?? null) === $context['kind'] && ($source['resource_id'] ?? null) === ($context['resource_id'] ?? null) && ($source['mode'] ?? null) === $allowed[$context['kind']] && ($context['mode'] ?? null) === $allowed[$context['kind']], 409, 'Esta caja solo admite la obligacion y operacion autorizadas.');

            return;
        }
        abort_unless(($session->completion_context['schema_version'] ?? null) === 1 && $source !== null && ($source['order_id'] ?? null) === $session->completion_order_id && ($source['mode'] ?? null) === ($session->completion_context['mode'] ?? null), 409, 'Esta caja solo admite la cuenta y operacion autorizadas.');
    }
}
