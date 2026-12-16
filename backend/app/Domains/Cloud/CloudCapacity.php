<?php

namespace App\Domains\Cloud;

use Illuminate\Support\Facades\DB;

final class CloudCapacity
{
    public static function usage(int $tenantId): array
    {
        return ['branch' => self::activeCount($tenantId, 'branch'), 'employee' => self::activeCount($tenantId, 'employee'), 'terminal' => self::activeCount($tenantId, 'terminal')];
    }

    private static function activeCount(int $tenantId, string $kind): int
    {
        return match ($kind) {
            'branch' => DB::table('branches')->where('tenant_id', $tenantId)->where('is_active', true)->count(),
            'employee' => DB::table('users')->join('roles', function ($join) {
                $join->on('roles.id', '=', 'users.role_id')->on('roles.tenant_id', '=', 'users.tenant_id');
            })->where('users.tenant_id', $tenantId)->where('users.is_active', true)->where('roles.is_owner', false)->count(),
            'terminal' => DB::table('pos_terminals')->where('tenant_id', $tenantId)->where('is_active', true)->count(),
            default => throw new \LogicException('Cupo desconocido.'),
        };
    }

    // Caller holds the Tenant lock shared with subscription changes and business writes.
    // Only expansion is guarded: existing operations and legacy companies remain available.
    public static function assertBranchAvailable(int $tenantId): void
    {
        $license = CloudLicense::forCompany($tenantId);
        if ($license['mode'] === 'legacy') {
            return;
        }
        abort_unless(in_array($license['coverage_state'], ['active', 'trial', 'grace'], true) && $license['terms'], 409, 'No hay una licencia vigente que autorice ampliar sucursales. Las sucursales existentes conservan su acceso.');
        CloudEntitlements::assertInLicense($license, 'multi_branch');
        $capacity = $license['terms']['limits']['branch'];
        abort_unless($capacity['configured'], 409, 'El cupo de sucursales no esta definido en la licencia.');
        if ($capacity['unlimited']) {
            return;
        }
        $active = self::activeCount($tenantId, 'branch');
        abort_if($active >= $capacity['limit'], 409, 'Se alcanzo el cupo de sucursales activas de la licencia.');
    }

    public static function assertEmployeeAvailable(int $tenantId): void
    {
        $license = CloudLicense::forCompany($tenantId);
        if ($license['mode'] === 'legacy') {
            return;
        }
        abort_unless(in_array($license['coverage_state'], ['active', 'trial', 'grace'], true) && $license['terms'], 409, 'No hay una licencia vigente que autorice ampliar empleados. Las cuentas existentes conservan su acceso.');
        CloudEntitlements::assertInLicense($license, 'employees');
        $capacity = $license['terms']['limits']['employee'];
        abort_unless($capacity['configured'], 409, 'El cupo de empleados no esta definido en la licencia.');
        if ($capacity['unlimited']) {
            return;
        }
        // Owners are protected administrative accounts, not employee seats.
        $active = self::activeCount($tenantId, 'employee');
        abort_if($active >= $capacity['limit'], 409, 'Se alcanzo el cupo de empleados activos de la licencia.');
    }

    public static function assertTerminalAvailable(int $tenantId): void
    {
        $license = CloudLicense::forCompany($tenantId);
        if ($license['mode'] === 'legacy') {
            return;
        }
        abort_unless(in_array($license['coverage_state'], ['active', 'trial', 'grace'], true) && $license['terms'], 409, 'No hay una licencia vigente que autorice ampliar terminales.');
        CloudEntitlements::assertInLicense($license, 'pos');
        $capacity = $license['terms']['limits']['terminal'];
        abort_unless($capacity['configured'], 409, 'El cupo de terminales no esta definido en la licencia.');
        if ($capacity['unlimited']) {
            return;
        }
        $active = self::activeCount($tenantId, 'terminal');
        abort_if($active >= $capacity['limit'], 409, 'Se alcanzo el cupo de terminales registradas activas de la licencia.');
    }
}
