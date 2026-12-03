<?php

namespace App\Http\Controllers;

use App\Domains\Employees\SaveCommissionPolicy;
use App\Http\Requests\CommissionPolicyRequest;
use App\Models\Branch;
use App\Models\CommissionPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

final class CommissionPolicyController extends Controller
{
    public function context(Request $r)
    {
        SaveCommissionPolicy::authorize();
        $company = $r->user()->tenant()->firstOrFail();

        return ['branches' => Branch::orderBy('id')->get(['id', 'name', 'is_active']), 'currency' => $company->currency, 'timezone' => $company->timezone];
    }

    public function index(Request $r)
    {
        SaveCommissionPolicy::authorize();
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);

        return DB::transaction(function () use ($d) {
            $query = CommissionPolicy::where('branch_id', $d['branch_id']);
            $latest = (clone $query)->orderByDesc('revision')->first();
            $active = (clone $query)->where('effective_at', '<=', CarbonImmutable::now(config('app.timezone')))->orderByDesc('revision')->first();

            return JsonResource::collection((clone $query)->orderByDesc('revision')->paginate(20))->additional(['latest' => $latest, 'active' => $active]);
        });
    }

    public function store(CommissionPolicyRequest $r, SaveCommissionPolicy $service)
    {
        return response()->json(['data' => $service->execute($r->user(), $r->validated())], 201);
    }
}
