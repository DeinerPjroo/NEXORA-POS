<?php

namespace App\Domains\Sales;

use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Customers\SyncSaleLoyalty;
use App\Domains\Operations\Money;
use App\Domains\Orders\CourierCollections;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentCapture;
use App\Models\PaymentMethod;
use App\Models\PaymentVerificationRequest;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class RecordPayments
{
    // Solo se invoca dentro de una transacción con empresa y venta bloqueadas.
    public function execute(User $actor, Sale $sale, array $sessionData, array $lines, ?PaymentVerificationRequest $verification = null): void
    {
        ['prepared' => $prepared, 'sum' => $sum, 'balance' => $balance, 'custody' => $custody] = $this->prepare($actor, $sale, $sessionData, $lines, $verification?->commercial_context['allowed_payment_capabilities'] ?? []);
        if ($verification) {
            PaymentVerificationGuard::assertCommand($verification, $sale, $sessionData, $lines);
        }
        PaymentVerificationGuard::assertAvailable($sale, $lines, $verification);
        foreach ($prepared as $entry) {
            abort_if(! $verification && ($entry['configuration']['verification_requirement'] ?? 'off') === 'required', 422, 'Este metodo exige aprobacion previa. Envia una solicitud de verificacion.');
        }
        foreach ($lines as $index => $line) {
            ['method' => $method, 'configuration' => $configuration, 'instrument' => $instrument, 'evidence' => $evidence, 'cash' => $cash] = $prepared[$index];
            // Cada línea del mismo comando avanza la revisión bajo el bloqueo común.
            $step = $custody ? [] : [...$sessionData, 'cash_revision' => (int) $sessionData['cash_revision'] + $index];
            $movement = $cash && ! $custody ? app(CashLedger::class)->record($actor, $step, $sale->branch_id, $sale->currency, $line['amount'], 'income', 'Cobro recibo V-'.str_pad((string) $sale->receipt_number, 6, '0', STR_PAD_LEFT), ['order_id' => $sale->order_id, 'mode' => 'settle']) : null;
            if (! $cash) {
                app(CashLedger::class)->registerNonCash($step, $sale->branch_id, $sale->currency, ['order_id' => $sale->order_id, 'mode' => 'settle']);
            }
            $payment = Payment::create(['sale_id' => $sale->id, 'account_id' => $line['account_id'] ?? null, 'branch_id' => $sale->branch_id, 'cash_session_id' => $custody ? null : $sessionData['cash_session_id'],
                'cash_movement_id' => $movement?->id, 'actor_id' => $actor->id, 'tip_allocation_amount' => TipAllocation::value($line, (bool) $sale->tip_allocation_enabled), 'amount' => Money::normalize($line['amount']), 'method' => $method->code,
                'instrument_id' => $instrument?->id, 'instrument_snapshot' => PaymentInstrumentSelection::snapshot($instrument), 'payment_method_id' => $method->id, 'method_configuration' => $configuration, 'method_name' => $method->name, 'method_kind' => $method->kind, 'method_revision' => $method->revision,
                ...($verification ? ['verification_request_id' => $verification->id] : []), 'provenance' => $custody ? 'courier_cash' : 'operator', 'reference' => $line['reference'] ?? null, 'received_amount' => Money::normalize($line['received_amount']),
                'change_amount' => bcsub($line['received_amount'], $line['amount'], 4), 'created_at' => now()]);
            if ($evidence) {
                app(PaymentEvidenceService::class)->link($actor, $payment, $evidence);
            }
            if ($custody) {
                app(CourierCollections::class)->record($actor, $sale, $payment, $sessionData);
            }
        }
        $sale->status = $sale->refunds->isNotEmpty() ? 'partially_refunded' : (bccomp($sum, $balance, 4) === 0 ? 'paid' : 'partially_paid');
        $sale->revision++;
        $sale->save();
        $sale->unsetRelation('payments');
        $sale->unsetRelation('refunds');
        app(SyncSaleLoyalty::class)->execute($actor, $sale);
    }

    // Shared validation for payment recording and pending verification; creates no money or stock entries.
    public function prepare(User $actor, Sale $sale, array $sessionData, array $lines, array $continuation = []): array
    {
        if ($sale->exists) {
            $sale->load('payments', 'refunds', 'accounts');
        } else {
            foreach (['payments', 'refunds', 'accounts'] as $relation) {
                $sale->setRelation($relation, collect());
            }
        }
        TipAllocation::assertPayments($sale, $lines);
        $capabilities = CloudPaymentCapabilities::forOrder(Order::findOrFail($sale->order_id), $sale);
        $capabilities = array_values(array_unique([...$capabilities, ...array_intersect($continuation, array_keys(CloudPaymentCapabilities::AVAILABLE))]));
        $custody = isset($sessionData['custody_delivery_id']);
        abort_if($custody && (count($lines) !== 1 || $sale->accounts->isNotEmpty() || $sale->payments->isNotEmpty() || bccomp($lines[0]['amount'], $sale->total, 4) !== 0), 422, 'El cobro en reparto inicial debe ser completo, sin división ni pagos anteriores.');
        $balance = app(SaleBalance::class)->amounts($sale)['balance_due'];
        $accountBalances = collect(app(SplitAccounts::class)->balances($sale))->keyBy('id')->map(fn ($account) => $account['balance_due'])->all();
        $sum = '0.0000';
        foreach ($lines as $line) {
            if (bccomp($line['amount'], '0', 4) <= 0) {
                throw ValidationException::withMessages(['payments' => 'Cada pago debe ser mayor que cero.']);
            }
            if ($sale->accounts->isNotEmpty()) {
                if (! isset($line['account_id'])) {
                    throw ValidationException::withMessages(['payments' => 'Asigna cada pago a una cuenta de esta venta.']);
                }
                abort_unless(array_key_exists($line['account_id'], $accountBalances), 404);
                if (bccomp($line['amount'], $accountBalances[$line['account_id']], 4) > 0) {
                    throw ValidationException::withMessages(['payments' => 'Los pagos superan el saldo de la cuenta elegida.']);
                }
                $accountBalances[$line['account_id']] = bcsub($accountBalances[$line['account_id']], $line['amount'], 4);
            } elseif (isset($line['account_id'])) {
                throw ValidationException::withMessages(['payments' => 'Esta venta no tiene división de cuentas.']);
            }
            $sum = Money::bounded(bcadd($sum, $line['amount'], 4));
        }
        if (bccomp($sum, $balance, 4) > 0) {
            throw ValidationException::withMessages(['payments' => 'Los pagos superan el saldo pendiente de la venta.']);
        }
        $prepared = [];
        $evidenceIds = [];
        foreach ($lines as $index => $line) {
            $method = PaymentMethod::when(isset($line['payment_method_id']), fn ($q) => $q->whereKey($line['payment_method_id']), fn ($q) => $q->where('code', 'cash'))->lockForUpdate()->firstOrFail();
            abort_unless($method->is_active, 409, 'El metodo de pago esta inactivo.');
            abort_if(isset($line['payment_method_id']) && $method->revision !== (int) $line['method_revision'], 409, 'El metodo de pago cambio. Revisa sus datos.');
            $configuration = PaymentMethodPolicy::assertPayment($actor, $method, $sale, $lines, $sum, $balance);
            $instrument = PaymentInstrumentSelection::resolve($method, $sale, $line);
            $evidence = app(PaymentEvidenceService::class)->compatible($actor, $sale, $method, $line, $sessionData);
            if ($evidence) {
                abort_if(in_array($evidence->id, $evidenceIds, true), 409, 'Un comprobante solo puede aplicarse a un pago.');
                $evidenceIds[] = $evidence->id;
                $grant = PaymentCapture::findOrFail($evidence->capture_id)->commercial_context['allowed_payment_capabilities'] ?? [];
                $capabilities = array_values(array_unique([...$capabilities, ...array_intersect($grant, array_keys(CloudPaymentCapabilities::AVAILABLE))]));
            }
            $prepared[$index] = compact('method', 'configuration', 'instrument', 'evidence');
        }
        if (bccomp($sum, $balance, 4) < 0 || $sale->payments->isNotEmpty() || count($lines) > 1) {
            CloudPaymentCapabilities::assertAllowed($capabilities, 'partial_mixed');
        }
        foreach ($lines as $index => $line) {
            ['method' => $method, 'configuration' => $configuration, 'instrument' => $instrument, 'evidence' => $evidence] = $prepared[$index];
            $configuration['commercial_capabilities'] = $capabilities;
            $cash = $method->kind === 'cash';
            if (! $cash) {
                CloudPaymentCapabilities::assertAllowed($capabilities, 'manual_electronic');
            }
            if ($instrument) {
                CloudPaymentCapabilities::assertAllowed($capabilities, $instrument->kind === 'receiver' ? 'receivers' : 'card_terminals');
            }
            abort_if($custody && ! $cash, 422, 'La custodia admite únicamente efectivo realmente recibido.');
            if (bccomp($line['received_amount'], $line['amount'], 4) < 0 || (! $cash && (($configuration['require_reference'] && ! filled($line['reference'] ?? null)) || bccomp($line['received_amount'], $line['amount'], 4) !== 0))) {
                throw ValidationException::withMessages(['payments' => 'Revisa recibido y cambio; los pagos no efectivos exigen referencia e importe exacto.']);
            }
            $prepared[$index] = compact('method', 'configuration', 'instrument', 'evidence', 'cash');
        }

        return compact('prepared', 'sum', 'balance', 'capabilities', 'custody');
    }
}
