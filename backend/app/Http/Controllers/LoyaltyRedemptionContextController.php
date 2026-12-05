<?php

namespace App\Http\Controllers;

use App\Domains\Customers\LoyaltyRedemption;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

final class LoyaltyRedemptionContextController extends Controller
{
    public function __invoke(Order $order, LoyaltyRedemption $service)
    {
        return ['data' => DB::transaction(fn () => $service->context($order))];
    }
}
