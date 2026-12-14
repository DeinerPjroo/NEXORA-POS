<?php

namespace App\Domains\Sales;

use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Customers\LoyaltyRedemption;
use App\Domains\Customers\RedeemCoupon;
use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Operations\Money;
use App\Models\CashSession;
use App\Models\Order;
use App\Models\PaymentVerificationEvent;
use App\Models\PaymentVerificationRequest;
use App\Models\Sale;
use App\Models\SalesSetting;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class PaymentVerificationService
{
    public function create(User $actor, Order $order, array $data, ?Sale $sale = null): PaymentVerificationRequest
    {
        Gate::authorize('payments.verification.request');
        Gate::authorize('sales.collect');
        abort_unless($actor->canAccessBranch($order->branch_id), 403);

        return app(IdempotentOperation::class)->run($actor, 'payment.verification.create.'.$order->id, $data, PaymentVerificationRequest::class, function ($data) use ($actor, $order, $sale) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            abort_if($order->status === 'cancelled', 409, 'El pedido esta cancelado.');
            abort_unless($order->branch->is_active, 409, 'La sucursal esta inactiva.');
            $mode = $sale ? 'add' : 'collect';
            if ($sale) {
                $sale = Sale::lockForUpdate()->findOrFail($sale->id);
                abort_unless($sale->order_id === $order->id && in_array($sale->status, ['partially_paid', 'partially_refunded'], true), 409);
                $balance = app(SaleBalance::class)->amounts($sale)['balance_due'];
                abort_unless($sale->revision === (int) $data['sale_revision'] && bccomp($balance, $data['expected_balance'], 4) === 0, 409, 'La venta cambio. Actualiza antes de enviar.');
                $lines = $data['payments'];
            } else {
                abort_if($order->sale()->exists(), 409, 'El pedido ya tiene una venta; utiliza sus abonos.');
                $settings = SalesSetting::lockForUpdate()->firstOrFail();
                abort_unless($order->revision === (int) $data['order_revision'] && $settings->revision === (int) $data['settings_revision'], 409, 'Cambio el pedido o la configuracion.');
                $this->authorizeAdjustments($data);
                $quote = app(PrepareSaleQuote::class)->calculate($order, $settings, $data, now()->startOfSecond(), true);
                abort_unless(bccomp($quote['totals']['total'], $data['expected_total'], 4) === 0, 409, 'El total cambio.');
                $sale = new Sale([...$quote['totals'], 'tip_allocation_enabled' => (bool) ($data['tip_allocation_enabled'] ?? false), 'order_id' => $order->id, 'branch_id' => $order->branch_id, 'currency' => $order->currency, 'status' => 'paid']);
                $part = null;
                if (isset($data['split_count'])) {
                    $part = collect(app(SplitAccounts::class)->plan($sale->total, (int) $data['split_count']))->firstWhere('number', (int) $data['account_number']);
                    abort_unless($part, 422, 'Selecciona una cuenta valida.');
                }
                $line = ['amount' => $data['payment_amount'] ?? $part['amount'] ?? $sale->total, 'received_amount' => $data['received_amount'], 'reference' => $data['payment_reference'] ?? null];
                foreach (['payment_method_id', 'method_revision', 'instrument_id', 'instrument_revision', 'evidence_id', 'tip_allocation_amount'] as $key) {
                    if (isset($data[$key])) {
                        $line[$key] = $data[$key];
                    }
                }
                abort_if($part && bccomp($line['amount'], $part['amount'], 4) > 0, 422, 'El importe supera la cuenta elegida.');
                $lines = [$line];
            }
            app(CashLedger::class)->verifySession($data, $order->branch_id, $order->currency, ['order_id' => $order->id, 'mode' => 'settle']);
            $plan = app(RecordPayments::class)->prepare($actor, $sale, $data, $lines);
            CloudPaymentCapabilities::assertAllowed($plan['capabilities'], 'verification');
            abort_unless(collect($plan['prepared'])->contains(fn ($p) => ! $p['cash'] && ($p['configuration']['verification_requirement'] ?? 'off') !== 'off'), 422, 'Ningun metodo del envio tiene verificacion previa habilitada.');
            $separate = false;
            $summary = [];
            foreach ($lines as $i => $line) {
                $entry = $plan['prepared'][$i];
                $line['payment_method_id'] = $entry['method']->id;
                $line['method_revision'] = $entry['method']->revision;
                foreach (['payment_method_id', 'method_revision', 'instrument_id', 'instrument_revision', 'evidence_id', 'account_id'] as $key) {
                    if (isset($line[$key])) {
                        $line[$key] = (int) $line[$key];
                    }
                }
                foreach (['amount', 'received_amount'] as $key) {
                    $line[$key] = Money::normalize($line[$key]);
                }
                $line['reference'] ??= null;
                $lines[$i] = $line;
                $summary[] = [...$line, 'method_name' => $entry['method']->name, 'method_kind' => $entry['method']->kind, 'instrument' => PaymentInstrumentSelection::snapshot($entry['instrument'])];
                $separate = $separate || $entry['configuration']['verification_separate_approver'];
            }
            PaymentVerificationGuard::assertAvailable($sale, $lines);
            if ($mode === 'collect') {
                $data['payment_method_id'] = $lines[0]['payment_method_id'];
                $data['method_revision'] = $lines[0]['method_revision'];
                $data['payment_amount'] = $lines[0]['amount'];
            } else {
                $data['payments'] = $lines;
            }
            $request = PaymentVerificationRequest::create(['public_id' => (string) Str::uuid(), 'branch_id' => $order->branch_id, 'order_id' => $order->id, 'sale_id' => $sale->exists ? $sale->id : null, 'cash_session_id' => $data['cash_session_id'], 'created_by' => $actor->id, 'actor_mfa_version' => $actor->mfa_version, 'order_revision' => $order->revision, 'source_mode' => $mode, 'status' => 'pending', 'revision' => 1, 'amount' => $plan['sum'], 'currency' => $order->currency, 'command' => $data, 'summary' => ['lines' => $summary, 'separate_approver' => $separate], 'commercial_context' => ['allowed_payment_capabilities' => $plan['capabilities']], 'financial_key' => (string) Str::uuid()]);
            $this->event($actor, $request, 'requested', null, ['source_mode' => $mode]);

            return $request;
        });
    }

    public function resolve(User $actor, PaymentVerificationRequest $request, array $data): PaymentVerificationRequest
    {
        $this->authorizeResolution($actor, $request, $data['action']);

        return app(IdempotentOperation::class)->run($actor, 'payment.verification.resolve.'.$request->id, $data, PaymentVerificationRequest::class, function ($data) use ($actor, $request) {
            $request = PaymentVerificationRequest::lockForUpdate()->findOrFail($request->id);
            $this->authorizeResolution($actor, $request, $data['action']);
            abort_unless($request->status === 'pending' && $request->revision === (int) $data['revision'], 409, 'La solicitud ya cambio. Actualiza antes de continuar.');
            $details = [];
            if ($data['action'] === 'approve') {
                $creator = User::findOrFail($request->created_by);
                abort_unless($creator->is_active && $creator->mfa_version === $request->actor_mfa_version && $creator->canAccessBranch($request->branch_id) && $creator->hasPermission('sales.collect') && $creator->hasPermission('payments.verification.request'), 409, 'Los accesos del solicitante cambiaron. Cancela y registra una nueva solicitud.');
                abort_if($request->summary['separate_approver'] && $request->created_by === $actor->id, 403, 'Este metodo requiere otra persona autorizada.');
                $order = Order::lockForUpdate()->findOrFail($request->order_id);
                abort_unless($order->revision === $request->order_revision && $order->status !== 'cancelled' && $order->branch->is_active, 409, 'Cambio el pedido; cancela y registra una nueva solicitud.');
                $session = CashSession::findOrFail($request->cash_session_id);
                $command = [...$request->command, 'idempotency_key' => $request->financial_key, 'cash_revision' => $session->revision];
                $details['cash_revision'] = $session->revision;
                if ($request->source_mode === 'collect') {
                    $sale = app(CollectCash::class)->execute($actor, $order, $command, null, $request);
                } else {
                    $sale = Sale::lockForUpdate()->findOrFail($request->sale_id);
                    $details['sale_revision'] = $sale->revision;
                    $command['sale_revision'] = $sale->revision;
                    $command['expected_balance'] = app(SaleBalance::class)->amounts($sale)['balance_due'];
                    $sale = app(AddPayments::class)->execute($actor, $sale, $command, $request);
                }
                $request->resolved_sale_id = $sale->id;
                $details['sale_id'] = $sale->id;
            }
            $request->status = ['approve' => 'approved', 'reject' => 'rejected', 'cancel' => 'cancelled'][$data['action']];
            $request->revision++;
            $request->resolved_by = $actor->id;
            $request->resolved_at = now();
            $request->save();
            $this->event($actor, $request, $request->status, $data['reason'] ?? null, $details);

            return $request;
        });
    }

    private function authorizeResolution(User $actor, PaymentVerificationRequest $request, string $action): void
    {
        abort_unless($actor->canAccessBranch($request->branch_id), 403);
        if ($action === 'cancel' && $request->created_by === $actor->id) {
            Gate::authorize('payments.verification.request');
        } else {
            Gate::authorize('payments.verification.view');
            Gate::authorize('payments.verification.'.$action);
        }
        if ($action === 'approve') {
            Gate::authorize('sales.collect');
        }
    }

    private function authorizeAdjustments(array $data): void
    {
        if (RedeemCoupon::requested($data)) {
            RedeemCoupon::authorize();
        }
        if (LoyaltyRedemption::requested($data)) {
            LoyaltyRedemption::authorize();
        }
        if (bccomp(($data['discount_type'] ?? 'fixed') === 'percentage' ? $data['discount_value'] : ($data['discount_amount'] ?? '0'), '0', 4) > 0) {
            Gate::authorize('sales.discount');
        }
        if (bccomp($data['tip_amount'] ?? '0', '0', 4) > 0) {
            Gate::authorize('sales.tips');
            abort_unless(filter_var($data['tip_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN), 422, 'Confirma la propina voluntaria.');
        }
    }

    private function event(User $actor, PaymentVerificationRequest $request, string $action, ?string $reason, array $details): void
    {
        PaymentVerificationEvent::create(['request_id' => $request->id, 'actor_id' => $actor->id, 'action' => $action, 'revision' => $request->revision, 'reason' => $reason, 'details' => $details, 'created_at' => now()]);
        Audit::record('payment.verification.'.$action, 'Se registro una decision de verificacion de pago.', $actor, ['request_id' => $request->id, 'revision' => $request->revision, ...$details]);
    }
}
