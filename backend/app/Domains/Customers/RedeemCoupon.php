<?php

namespace App\Domains\Customers;

use App\Domains\Identity\Audit;
use App\Domains\Sales\SaleTotals;
use App\Models\Coupon;
use App\Models\CouponUse;
use App\Models\Order;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class RedeemCoupon
{
    public static function requested(array $data): bool
    {
        return isset($data['coupon_code']);
    }

    public static function authorize(): void
    {
        foreach (['orders.view', 'sales.collect', 'sales.discount', 'coupons.redeem'] as $key) {
            Gate::authorize($key);
        }
    }

    public function quote(Order $order, array $data, ?CarbonInterface $at = null, bool $confirm = false): ?array
    {
        if (! self::requested($data)) {
            return null;
        }
        self::authorize();
        abort_if(LoyaltyRedemption::requested($data), 422, 'El cupón no se combina con puntos.');
        abort_unless(($data['discount_type'] ?? 'fixed') === 'fixed' && bccomp($data['discount_amount'] ?? '0', '0', 4) === 0, 422, 'El cupón no se combina con otro descuento.');
        $query = Coupon::where('branch_id', $order->branch_id)->where('code', $data['coupon_code']);
        $coupon = ($confirm ? $query->lockForUpdate() : $query)->firstOrFail();
        $date = ($at ?? now())->copy()->setTimezone($coupon->timezone)->toDateString();
        abort_unless($coupon->is_active && $coupon->currency === $order->currency && $date >= $coupon->starts_on && $date <= $coupon->ends_on && in_array($order->channel, $coupon->channels, true), 409, 'El cupón no está disponible para este pedido o fecha.');
        abort_unless(bccomp(SaleTotals::round($order->subtotal), $coupon->minimum_subtotal, 4) >= 0, 422, 'El subtotal no alcanza la compra mínima.');
        $uses = CouponUse::where('coupon_id', $coupon->id)->count();
        abort_unless($uses < $coupon->maximum_uses, 409, 'El cupón alcanzó su límite de usos.');
        if ($confirm || isset($data['coupon_revision'])) {
            abort_unless(isset($data['coupon_revision'], $data['expected_coupon_uses']) && $coupon->revision === (int) $data['coupon_revision'] && $uses === (int) $data['expected_coupon_uses'], 409, 'El cupón o sus usos cambiaron. Vuelve a consultar.');
        }

        return ['schema_version' => 1, 'coupon_id' => $coupon->id, 'code' => $coupon->code, 'name' => $coupon->name, 'revision' => $coupon->revision, 'expected_uses' => $uses, 'discount_amount' => $coupon->discount_amount, 'minimum_subtotal' => $coupon->minimum_subtotal, 'maximum_uses' => $coupon->maximum_uses, 'currency' => $coupon->currency, 'timezone' => $coupon->timezone, 'starts_on' => $coupon->starts_on, 'ends_on' => $coupon->ends_on, 'channels' => $coupon->channels, 'return_rule' => 'never_restore_use'];
    }

    public function adjustments(array $data, ?array $coupon): array
    {
        return $coupon ? [...$data, 'discount_type' => 'fixed', 'discount_amount' => $coupon['discount_amount'], 'discount_reason' => 'Cupón '.$coupon['code']] : $data;
    }

    public function record(User $actor, Sale $sale, array $coupon): void
    {
        abort_unless(DB::transactionLevel() > 0 && $sale->coupon_redemption === $coupon, 500);
        $use = CouponUse::create(['branch_id' => $sale->branch_id, 'coupon_id' => $coupon['coupon_id'], 'sale_id' => $sale->id, 'actor_id' => $actor->id, 'snapshot' => $coupon, 'created_at' => now()]);
        Audit::record('customer.coupon.redeemed', 'Se aplicó el cupón dentro de la venta; devolver dinero no repone el uso.', $actor, ['sale_id' => $sale->id, 'coupon_use_id' => $use->id]);
    }
}
