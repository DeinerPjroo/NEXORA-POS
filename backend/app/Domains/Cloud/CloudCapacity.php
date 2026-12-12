<?php

namespace App\Domains\Cloud;

use Illuminate\Support\Facades\DB;

final class CloudCapacity
{
    // Caller holds the Tenant lock shared with subscription changes and business writes.
    // Only expansion is guarded: existing operations and legacy companies remain available.
    public static function assertBranchAvailable(int $tenantId): void
    {
        $license = CloudLicense::forCompany($tenantId);
        if ($license['mode'] === 'legacy') {
            return;
        }
        abort_unless(in_array($license['coverage_state'], ['active', 'trial', 'grace'], true) && $license['terms'], 409, 'No hay una licencia vigente que autorice ampliar sucursales. Las sucursales existentes conservan su acceso.');
        $capacity = $license['terms']['limits']['branch'];
        abort_unless($capacity['configured'], 409, 'El cupo de sucursales no esta definido en la licencia.');
        if ($capacity['unlimited']) {
            return;
        }
        $active = DB::table('branches')->where('tenant_id', $tenantId)->where('is_active', true)->count();
        abort_if($active >= $capacity['limit'], 409, 'Se alcanzo el cupo de sucursales activas de la licencia.');
    }
}
