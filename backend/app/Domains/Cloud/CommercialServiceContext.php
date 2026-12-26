<?php

namespace App\Domains\Cloud;

use App\Domains\Development\HistoricalSimulation;

final class CommercialServiceContext
{
    public static function capture(int $tenantId, array $required = []): array
    {
        $license = CloudLicense::forCompany($tenantId);
        foreach ($required as $module) {
            CloudEntitlements::assertInLicense($license, $module);
        }

        return self::fromLicense($license);
    }

    public static function fromLicense(array $license): array
    {
        $covered = in_array($license['coverage_state'], ['active', 'trial', 'grace'], true) && $license['terms'];
        $allowed = $license['mode'] === 'legacy' ? array_keys(CloudModules::AVAILABLE) : ($covered ? array_column($license['terms']['modules'], 'code') : []);

        $context = ['allowed_payment_capabilities' => CloudPaymentCapabilities::codes($license), 'schema_version' => 1, 'captured_at' => $license['evaluated_at'], 'mode' => $license['mode'], 'revision' => $license['revision'], 'allowed_modules' => array_values(array_intersect($allowed, array_keys(CloudModules::AVAILABLE)))];

        return isset($license['offline_local']) ? OfflineOperationAccess::serviceContext($context, $license['offline_local']) : $context;
    }

    public static function permits(?array $context, string $module): bool
    {
        if (OfflineOperationalContext::requested() && (! isset($context['offline_admission']) || ! OfflineOperationAccess::valid($context['offline_admission']) || $context['offline_admission']['modules'] !== ($context['allowed_modules'] ?? null))) {
            return false;
        }
        if (! array_key_exists($module, CloudModules::AVAILABLE)) {
            throw new \LogicException('Modulo comercial desconocido.');
        }

        // Missing historical context is intentionally preserved, never backfilled with invented terms.
        return $context === null || (($context['schema_version'] ?? null) === 1 && is_array($context['allowed_modules'] ?? null) && (in_array($module, $context['allowed_modules'], true) || ($module === 'cash' && in_array('pos', $context['allowed_modules'], true))));
    }

    public static function inherit(int $tenantId, ?array $parent): ?array
    {
        if (OfflineOperationalContext::requested()) {
            return self::capture($tenantId);
        }
        if ($parent === null) {
            return null;
        }
        $current = self::capture($tenantId);
        $current['allowed_payment_capabilities'] = array_values(array_unique([...$current['allowed_payment_capabilities'], ...(($parent['schema_version'] ?? null) === 1 ? ($parent['allowed_payment_capabilities'] ?? CloudPaymentCapabilities::LEGACY) : [])]));
        if (($parent['schema_version'] ?? null) === 1 && is_array($parent['allowed_modules'] ?? null)) {
            $current['allowed_modules'] = array_values(array_unique([...$current['allowed_modules'], ...array_intersect(array_filter($parent['allowed_modules'], 'is_string'), array_keys(CloudModules::AVAILABLE))]));
        }

        return $current;
    }

    public static function assertContinuation(int $tenantId, ?array $context, string $module): void
    {
        if (HistoricalSimulation::metadata() !== null) {
            CloudEntitlements::assertModuleChange($tenantId, $module);

            return;
        }
        if (! self::permits($context, $module)) {
            CloudEntitlements::assertModuleChange($tenantId, $module);
        }
    }
}
