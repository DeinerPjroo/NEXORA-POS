<?php

namespace App\Http\Controllers;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Customers\Memberships;
use App\Http\Requests\CustomerMembershipRequest;
use App\Http\Requests\MembershipProgramRequest;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerMembership;
use App\Models\MembershipProgram;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

final class MembershipController extends Controller
{
    public function programs(Request $r)
    {
        Memberships::authorize();
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'status' => ['sometimes', 'in:active,all'], 'search' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);
        $q = MembershipProgram::where('branch_id', $d['branch_id'])->when(($d['status'] ?? 'active') === 'active', fn ($q) => $q->where('is_active', true));
        if (filled($d['search'] ?? null)) {
            $q->where(function ($q) use ($d) {
                $p = CatalogSearch::pattern($d['search']);
                $q->whereRaw("name LIKE ? ESCAPE '!'", [$p])->orWhereRaw("code LIKE ? ESCAPE '!'", [$p]);
            });
        }

        return JsonResource::collection($q->orderBy('name')->orderBy('id')->paginate(20));
    }

    public function saveProgram(MembershipProgramRequest $r, Memberships $s, ?MembershipProgram $membershipProgram = null)
    {
        return response()->json(['data' => $s->saveProgram($r->user(), $r->validated(), $membershipProgram)], $membershipProgram ? 200 : 201);
    }

    public function index(Request $r, Customer $customer, Memberships $s)
    {
        Memberships::authorize();
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return DB::transaction(function () use ($r, $customer, $s) {
            $customer = Customer::findOrFail($customer->id);
            $q = CustomerMembership::where('customer_id', $customer->id);
            $latest = (clone $q)->latest('id')->first();

            return JsonResource::collection($q->latest('id')->paginate(20))->additional(['latest' => $latest, 'state' => $s->state($latest), 'customer' => $customer->only('id', 'branch_id', 'revision', 'name', 'is_active'), 'timezone' => $r->user()->tenant()->firstOrFail()->timezone]);
        });
    }

    public function store(CustomerMembershipRequest $r, Customer $customer, Memberships $s)
    {
        return response()->json(['data' => $s->record($r->user(), $customer, $r->validated())], 201);
    }
}
