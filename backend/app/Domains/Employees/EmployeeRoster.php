<?php

namespace App\Domains\Employees;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class EmployeeRoster
{
    public function query(User $actor, int $branchId, ?string $search): Builder
    {
        $branch = Branch::findOrFail($branchId);

        return User::where('tenant_id', $actor->tenant_id)->where('is_active', true)->whereHas('role', fn ($q) => $q->where('is_owner', false))->where(fn ($q) => $q->where('all_branches', true)->orWhereExists(fn ($s) => $s->selectRaw('1')->from('employee_branches')->whereColumn('employee_branches.user_id', 'users.id')->whereColumn('employee_branches.tenant_id', 'users.tenant_id')->where('branch_id', $branch->id)))->when(! empty($search), fn ($q) => $q->where('name', 'like', '%'.$search.'%'));
    }
}
