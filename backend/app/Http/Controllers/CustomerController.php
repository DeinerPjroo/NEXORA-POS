<?php

namespace App\Http\Controllers;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Orders\SaveCustomer;
use App\Http\Requests\CustomerAddressRequest;
use App\Http\Requests\CustomerRequest;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

final class CustomerController extends Controller
{
    public function context(Request $r)
    {
        Gate::authorize('customers.view');

        return ['branches' => Branch::orderBy('name')->get(['id', 'name', 'is_active']), 'timezone' => $r->user()->tenant()->firstOrFail()->timezone];
    }

    public function index(Request $r)
    {
        Gate::authorize('customers.view');
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'status' => ['sometimes', 'in:active,inactive,all'], 'search' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);
        $query = Customer::where('branch_id', $d['branch_id'])->with(['addresses' => fn ($q) => $q->where('is_active', true)]);
        if (($d['status'] ?? 'active') !== 'all') {
            $query->where('is_active', ($d['status'] ?? 'active') === 'active');
        }
        if (filled($d['search'] ?? null)) {
            $query->where(function ($q) use ($d) {
                $pattern = CatalogSearch::pattern($d['search']);
                $q->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])->orWhereRaw("phone LIKE ? ESCAPE '!'", [$pattern]);
                $digits = preg_replace('/\D+/', '', $d['search']);
                if ($digits !== '') {
                    $q->orWhere('phone_digits', 'like', '%'.$digits.'%');
                }
            });
        }

        return JsonResource::collection($query->orderBy('name')->orderBy('id')->paginate(20));
    }

    public function show(Customer $customer)
    {
        Gate::authorize('customers.view');

        return ['data' => $customer->load('addresses')];
    }

    public function history(Request $r, Customer $customer)
    {
        Gate::authorize('customers.view');
        Gate::authorize('orders.view');
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $orders = Order::where('branch_id', $customer->branch_id)
            ->where(fn ($q) => $q->where('customer_id', $customer->id)->orWhereHas('delivery', fn ($delivery) => $delivery->where('customer_id', $customer->id)))
            ->latest('id')->paginate(20, ['id', 'channel', 'status', 'created_at']);

        // Only persisted identity links qualify; never match names or phone numbers.
        return JsonResource::collection($orders);
    }

    public function store(CustomerRequest $r, SaveCustomer $s)
    {
        $customer = $s->execute($r->user(), $r->validated())->load('addresses');

        return response()->json(['data' => [...$customer->toArray(), 'saved_address_id' => isset($r->validated()['initial_address']) ? $customer->addresses->first()?->id : null]], 201);
    }

    public function update(CustomerRequest $r, Customer $customer, SaveCustomer $s)
    {
        return ['data' => $s->execute($r->user(), $r->validated(), $customer)->load('addresses')];
    }

    public function storeAddress(CustomerAddressRequest $r, Customer $customer, SaveCustomer $s)
    {
        $address = $s->address($r->user(), $customer, $r->validated());

        return response()->json(['data' => [...$customer->refresh()->load('addresses')->toArray(), 'saved_address_id' => $address->id]], 201);
    }

    public function updateAddress(CustomerAddressRequest $r, Customer $customer, CustomerAddress $customerAddress, SaveCustomer $s)
    {
        $address = $s->address($r->user(), $customer, $r->validated(), $customerAddress);

        return ['data' => [...$customer->refresh()->load('addresses')->toArray(), 'saved_address_id' => $address->id]];
    }
}
