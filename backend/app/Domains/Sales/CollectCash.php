<?php

namespace App\Domains\Sales;

use App\Domains\Customers\CaptureSaleLoyalty;
use App\Domains\Customers\LoyaltyRedemption;
use App\Domains\Customers\RedeemCoupon;
use App\Domains\Employees\CaptureSaleCommission;
use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Order;
use App\Models\PaymentVerificationRequest;
use App\Models\Sale;
use App\Models\SalesSetting;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CollectCash
{
    public function execute(User $actor, Order $order, array $data, ?int $custodyDeliveryId = null, ?PaymentVerificationRequest $verification = null): Sale
    {
        Gate::authorize('sales.collect');
        if (RedeemCoupon::requested($data)) {
            RedeemCoupon::authorize();
        }
        if (LoyaltyRedemption::requested($data)) {
            LoyaltyRedemption::authorize();
        }
        if ($custodyDeliveryId !== null) {
            Gate::authorize('orders.view');
            Gate::authorize('orders.manage');
            $data['custody_delivery_id'] = $custodyDeliveryId;
        }
        if (bccomp(($data['discount_type'] ?? 'fixed') === 'percentage' ? $data['discount_value'] : $data['discount_amount'], '0', 4) > 0) {
            Gate::authorize('sales.discount');
        }
        if (bccomp($data['tip_amount'] ?? '0', '0', 4) > 0) {
            Gate::authorize('sales.tips');
            if (! filter_var($data['tip_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                throw ValidationException::withMessages(['tip_confirmed' => 'Confirma que la propina fue aceptada voluntariamente.']);
            }
        }

        return app(IdempotentOperation::class)->run($actor, 'sale.collect.'.$order->id, $data, Sale::class, function ($data) use ($actor, $order, $verification) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $settings = SalesSetting::lockForUpdate()->firstOrFail();
            abort_unless($order->revision === (int) $data['order_revision'] && $settings->revision === (int) $data['settings_revision'], 409, 'Cambió el pedido o la configuración. Revisa el total antes de cobrar.');
            $branch = $order->branch()->lockForUpdate()->firstOrFail();
            abort_unless($branch->is_active, 409, 'La sucursal está inactiva.');
            $at = now()->startOfSecond();
            $loyalty = app(LoyaltyRedemption::class);
            $couponService = app(RedeemCoupon::class);
            ['redemption' => $redemption, 'coupon' => $coupon, 'adjusted' => $adjusted, 'totals' => $totals] = app(PrepareSaleQuote::class)->calculate($order, $settings, $data, $at, true);
            abort_unless(bccomp($totals['total'], $data['expected_total'], 4) === 0, 409, 'El total cambió. Revisa el cobro.');
            $sale = Sale::create([...$totals, 'tip_allocation_enabled' => (bool) ($data['tip_allocation_enabled'] ?? false), 'branch_id' => $branch->id, 'order_id' => $order->id, 'created_by' => $actor->id,
                'receipt_number' => $settings->next_receipt_number, 'status' => 'paid', 'business_name' => $actor->tenant()->value('name'),
                'branch_name' => $branch->name, 'branch_address' => $branch->address, 'discount_reason' => $adjusted['discount_reason'] ?? null, 'tip_confirmed' => bccomp($totals['tip_amount'], '0', 4) > 0, 'coupon_redemption' => $coupon, 'loyalty_redemption' => $redemption, 'created_at' => $at])->refresh();
            if ($coupon) {
                $couponService->record($actor, $sale, $coupon);
            }
            $loyaltySnapshot = app(CaptureSaleLoyalty::class)->execute($actor, $sale, $redemption);
            if ($redemption) {
                $loyalty->spend($actor, $sale, $loyaltySnapshot, $redemption);
            }
            if (isset($data['split_count'])) {
                app(SplitAccounts::class)->create($sale, (int) $data['split_count']);
            }
            $account = isset($data['split_count']) ? $sale->accounts()->where('number', $data['account_number'])->first() : null;
            if (isset($data['split_count']) && ! $account) {
                throw ValidationException::withMessages(['account_number' => 'Elige una cuenta de la división confirmada.']);
            }
            $line = ['amount' => $data['payment_amount'] ?? $account?->amount ?? $sale->total, 'received_amount' => $data['received_amount'], 'reference' => $data['payment_reference'] ?? null, 'account_id' => $account?->id];
            if (isset($data['tip_allocation_amount'])) {
                $line['tip_allocation_amount'] = $data['tip_allocation_amount'];
            }
            if (isset($data['payment_method_id'])) {
                $line += ['payment_method_id' => $data['payment_method_id'], 'method_revision' => $data['method_revision']];
            }
            if (isset($data['evidence_id'])) {
                $line['evidence_id'] = $data['evidence_id'];
            }
            if (isset($data['instrument_id'])) {
                $line += ['instrument_id' => $data['instrument_id'], 'instrument_revision' => $data['instrument_revision']];
            }
            app(RecordPayments::class)->execute($actor, $sale, $data, [$line], $verification);
            app(CaptureSaleCommission::class)->execute($actor, $sale);
            $settings->next_receipt_number++;
            $settings->save();
            $order->revision++;
            $order->save();
            Audit::record($sale->status === 'paid' ? 'sale.paid' : 'sale.partially_paid', 'Se registró una venta con pago declarado por el operador.', $actor, ['sale_id' => $sale->id, 'order_id' => $order->id, 'total' => $sale->total, 'provenance' => isset($data['custody_delivery_id']) ? 'courier_cash' : 'operator', 'discount_type' => $sale->discount_type, 'discount_value' => $sale->discount_value, 'tip_amount' => $sale->tip_amount, 'tip_confirmed' => $sale->tip_confirmed, 'tip_tax_mode' => $sale->tip_tax_mode, 'account_count' => $sale->accounts->count(), 'initial_account_number' => $account?->number]);

            return $sale;
        });
    }
}
