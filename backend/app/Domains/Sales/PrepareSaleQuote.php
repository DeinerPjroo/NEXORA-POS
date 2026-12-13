<?php

namespace App\Domains\Sales;

use App\Domains\Customers\LoyaltyRedemption;
use App\Domains\Customers\RedeemCoupon;
use App\Models\Order;
use App\Models\SalesSetting;
use Carbon\CarbonInterface;

final class PrepareSaleQuote
{
    public function calculate(Order $order, SalesSetting $settings, array $data, ?CarbonInterface $at = null, bool $confirmCoupon = false): array
    {
        $loyalty = app(LoyaltyRedemption::class);
        $redemption = $loyalty->quote($order, $data, $at);
        $adjusted = $loyalty->adjustments($data, $redemption);
        $coupons = app(RedeemCoupon::class);
        $coupon = $coupons->quote($order, $data, $at, $confirmCoupon);
        $adjusted = $coupons->adjustments($adjusted, $coupon);
        $totals = app(SaleTotals::class)->calculate($order, $settings, $adjusted['discount_amount'] ?? '0', $adjusted);

        return compact('redemption', 'coupon', 'adjusted', 'totals');
    }
}
