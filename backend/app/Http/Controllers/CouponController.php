<?php

namespace App\Http\Controllers;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Customers\SaveCoupon;
use App\Http\Requests\CouponRequest;
use App\Models\Branch;
use App\Models\Coupon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CouponController extends Controller
{
    public function context(Request $r)
    {
        SaveCoupon::authorize();
        $company = $r->user()->tenant()->firstOrFail();

        return ['branches' => Branch::orderBy('id')->get(['id', 'name', 'is_active']), 'currency' => $company->currency, 'timezone' => $company->timezone];
    }

    public function index(Request $r)
    {
        SaveCoupon::authorize();
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'status' => ['sometimes', 'in:active,all'], 'search' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);
        $q = Coupon::where('branch_id', $d['branch_id'])->when(($d['status'] ?? 'active') === 'active', fn ($q) => $q->where('is_active', true));
        if (filled($d['search'] ?? null)) {
            $q->where(function ($q) use ($d) {
                $p = CatalogSearch::pattern($d['search']);
                $q->whereRaw("name LIKE ? ESCAPE '!'", [$p])->orWhereRaw("code LIKE ? ESCAPE '!'", [$p]);
            });
        }

        return JsonResource::collection($q->orderBy('name')->orderBy('id')->paginate(20));
    }

    public function saveProgram(CouponRequest $r, SaveCoupon $s, ?Coupon $coupon = null)
    {
        return response()->json(['data' => $s->execute($r->user(), $r->validated(), $coupon)], $coupon ? 200 : 201);
    }
}
