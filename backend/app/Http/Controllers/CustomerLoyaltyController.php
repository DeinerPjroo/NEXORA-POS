<?php

namespace App\Http\Controllers;

use App\Domains\Customers\LoyaltyBalance;
use App\Models\Customer;
use App\Models\LoyaltyEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CustomerLoyaltyController extends Controller
{
    public function __invoke(Request $r, Customer $customer)
    {
        Gate::authorize('customers.view');
        Gate::authorize('loyalty.view');
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return DB::transaction(function () use ($customer) {
            $query = LoyaltyEntry::where('customer_id', $customer->id)->where('branch_id', $customer->branch_id);
            $balance = app(LoyaltyBalance::class)->amount($customer->id, $customer->branch_id);

            return JsonResource::collection((clone $query)->latest('id')->paginate(20, ['id', 'sale_id', 'kind', 'points', 'original_entry_id', 'created_at']))->additional(['balance' => $balance]);
        });
    }
}
