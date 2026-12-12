<?php

namespace App\Http\Controllers;

use App\Domains\Cash\DefaultRegister;
use App\Domains\Cloud\CloudCapacity;
use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Identity\Audit;
use App\Domains\Tenancy\BranchLifecycle;
use App\Domains\Tenancy\TenantContext;
use App\Http\Requests\BranchRequest;
use App\Models\Branch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class BranchController extends Controller
{
    public function index()
    {
        Gate::authorize('viewAny', Branch::class);

        return Branch::orderBy('id')->get();
    }

    public function store(BranchRequest $request)
    {
        Gate::authorize('create', Branch::class);
        $branch = DB::transaction(function () use ($request) {
            if ((bool) ($request->validated()['is_active'] ?? true)) {
                CloudCapacity::assertBranchAvailable(app(TenantContext::class)->id());
            } else {
                CloudEntitlements::assertModuleChange(app(TenantContext::class)->id(), 'multi_branch');
            }
            $branch = Branch::create($request->validated());
            DefaultRegister::create($branch);
            Audit::record('branch.created', 'Se creó la sucursal '.$branch->name.'.', $request->user(), ['branch_id' => $branch->id]);

            return $branch;
        });

        return response()->json($branch, 201);
    }

    public function update(BranchRequest $request, Branch $branch)
    {
        Gate::authorize('update', $branch);

        return DB::transaction(function () use ($request, $branch) {
            $values = $request->validated();
            if (array_key_exists('is_active', $values)) {
                BranchLifecycle::setActive($branch, (bool) $values['is_active']);
                unset($values['is_active']);
            }
            $branch->update($values);
            Audit::record('branch.updated', 'Se actualizó la sucursal '.$branch->name.'.', $request->user(), ['branch_id' => $branch->id]);

            return $branch;
        });
    }
}
