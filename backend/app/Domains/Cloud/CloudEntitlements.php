<?php

namespace App\Domains\Cloud;

final class CloudEntitlements
{
    // Caller holds the Tenant lock. Protect new changes, never erase published state.
    public static function assertModuleChange(int $tenantId, string $module): void
    {
        if (! array_key_exists($module, CloudModules::AVAILABLE)) {
            throw new \LogicException('Modulo comercial desconocido.');
        }
        $license = CloudLicense::forCompany($tenantId);
        if ($license['mode'] === 'legacy') {
            return;
        }
        abort_unless(in_array($license['coverage_state'], ['active', 'trial', 'grace'], true) && $license['terms'], 409, 'No hay una licencia vigente que autorice nuevos cambios en este modulo. La configuracion publicada se conserva.');
        foreach ($license['terms']['modules'] as $entry) {
            if ($entry['code'] === $module && $entry['available_in_application']) {
                return;
            }
        }
        abort(403, 'La licencia no incluye el modulo '.CloudModules::AVAILABLE[$module].'.');
    }
}
