<?php

namespace App\Domains\Tenancy;

use App\Domains\Cloud\CloudCapacity;
use App\Domains\Cloud\CompanyAccess;
use App\Models\Branch;
use Illuminate\Support\Facades\DB;

final class BranchLifecycle
{
    // Caller must hold the Tenant lock, shared with all business writes.
    public static function setActive(Branch $branch, bool $active): void
    {
        if ($branch->is_active === $active) {
            return;
        }
        if ($active) {
            CloudCapacity::assertBranchAvailable($branch->tenant_id);
        }
        if (! $active) {
            CompanyAccess::assertQuiescent($branch->tenant_id, $branch->id);
            abort_if(DB::table('dining_reservations')->where('tenant_id', $branch->tenant_id)->where('branch_id', $branch->id)->where('status', 'booked')->exists(), 409, 'Hay reservas pendientes en esta sucursal. Resuelvelas antes de desactivar.');
            abort_if(DB::table('employee_shifts')->where('tenant_id', $branch->tenant_id)->where('branch_id', $branch->id)->where('ends_at', '>', now())->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('employee_shift_cancellations')->whereColumn('employee_shift_cancellations.employee_shift_id', 'employee_shifts.id')->whereColumn('employee_shift_cancellations.tenant_id', 'employee_shifts.tenant_id');
            })->exists(), 409, 'Hay turnos pendientes en esta sucursal. Resuelvelos antes de desactivar.');
        }
        $branch->update(['is_active' => $active]);
    }
}
