<?php

namespace App\Domains\Cloud;

final class CloudEntitlements
{
    // Caller holds the Tenant lock. Protect new changes, never erase published state.
    public static function assertModuleChange(int $tenantId, string $module): void
    {
        self::assertInLicense(CloudLicense::forCompany($tenantId), $module);
    }

    public static function assertModules(int $tenantId, array $modules): void
    {
        $license = CloudLicense::forCompany($tenantId);
        foreach ($modules as $module) {
            if (isset($license['offline_local'])) {
                abort_unless(array_key_exists($module, CloudModules::AVAILABLE) && in_array($module, $license['offline_local']['claims']['modules'], true), 403, 'Read module not contracted.');

                continue;
            }
            self::assertInLicense($license, $module);
        }
    }

    public static function assertInLicense(array $license, string $module): void
    {
        if (! array_key_exists($module, CloudModules::AVAILABLE)) {
            throw new \LogicException('Modulo comercial desconocido.');
        }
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

    public static function summary(int $tenantId): array
    {
        return self::fromLicense(CloudLicense::forCompany($tenantId));
    }

    public static function fromLicense(array $license): array
    {
        $legacy = $license['mode'] === 'legacy';
        $covered = in_array($license['coverage_state'], ['active', 'trial', 'grace'], true) && $license['terms'];
        $enabled = $covered ? array_column($license['terms']['modules'], 'code') : [];
        $modules = [];
        foreach (CloudModules::AVAILABLE as $code => $label) {
            $modules[$code] = ['label' => $label, 'can_start' => $legacy || ($covered && in_array($code, $enabled, true))];
        }

        $caps = [];
        foreach (CloudPaymentCapabilities::AVAILABLE as $code => $label) {
            $caps[$code] = ['label' => $label, 'can_start' => in_array($code, CloudPaymentCapabilities::codes($license), true)];
        }

        return ['payment_capabilities' => $caps, 'mode' => $license['mode'], 'coverage_state' => $license['coverage_state'], 'modules' => $modules, 'existing_operations_preserved' => true];
    }
}
