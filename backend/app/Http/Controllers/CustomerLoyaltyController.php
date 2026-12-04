<?php

namespace App\Http\Controllers;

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
            abort_if((clone $query)->count() > 50000, 422, 'El historial supera el límite de consulta.');
            $balance = '0';
            foreach ((clone $query)->orderBy('id')->cursor() as $entry) {
                $balance = $entry->kind === 'earn' ? bcadd($balance, $entry->points, 0) : bcsub($balance, $entry->points, 0);
            }

            return JsonResource::collection((clone $query)->latest('id')->paginate(20, ['id', 'sale_id', 'kind', 'points', 'original_entry_id', 'created_at']))->additional(['balance' => $balance]);
        });
    }
}
