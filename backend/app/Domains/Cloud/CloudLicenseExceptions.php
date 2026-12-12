<?php

namespace App\Domains\Cloud;

use App\Models\CloudLicenseException;
use Carbon\CarbonImmutable;

final class CloudLicenseExceptions
{
    public static function latest(int $tenant, int $root, int $period)
    {
        $scope = CloudLicenseException::where('tenant_id', $tenant)->where('cloud_subscription_id', $root)->where('source_event_id', $period);

        return (clone $scope)->whereIn('revision', (clone $scope)->selectRaw('MAX(revision)')->groupBy('resource'))->get();
    }

    public static function apply(array $base, int $tenant, int $root, int $period, CarbonImmutable $now): array
    {
        $terms = $base;
        $active = [];
        $modules = array_column($terms['modules'], null, 'code');
        foreach (self::latest($tenant, $root, $period) as $row) {
            if ($now->lt($row->starts_at) || $now->gte($row->ends_at)) {
                continue;
            }
            if ($row->schema_version !== 1 || ! in_array($row->action, ['set', 'withdraw'], true)) {
                return ['terms' => null, 'active' => []];
            }
            if ($row->action === 'withdraw') {
                continue;
            }
            if (str_starts_with($row->resource, 'capability:')) {
                $code = substr($row->resource, 11);
                if (! isset(CloudPaymentCapabilities::AVAILABLE[$code]) || ! is_bool($row->value['enabled'] ?? null)) {
                    return ['terms' => null, 'active' => []];
                }
                $caps = array_column($terms['payment_capabilities'] ?? [], null, 'code');
                unset($caps[$code]);
                if ($row->value['enabled']) {
                    $caps[$code] = ['code' => $code, 'label' => $row->resource_label, 'available_in_application' => true, 'legacy_compatibility' => false];
                }$terms['payment_capabilities'] = array_values($caps);
            } elseif (str_starts_with($row->resource, 'module:')) {
                $code = substr($row->resource, 7);
                if (! is_bool($row->value['enabled'] ?? null)) {
                    return ['terms' => null, 'active' => []];
                }
                if ($row->value['enabled']) {
                    $modules[$code] = ['code' => $code, 'label' => $row->resource_label, 'available_in_application' => array_key_exists($code, CloudModules::AVAILABLE)];
                } else {
                    unset($modules[$code]);
                }
            } else {
                $kind = substr($row->resource, 6);
                if (! str_starts_with($row->resource, 'limit:') || ! in_array($kind, ['branch', 'employee', 'terminal', ...array_keys(CloudPaymentCapabilities::LIMITS)], true) || ! is_bool($row->value['unlimited'] ?? null)) {
                    return ['terms' => null, 'active' => []];
                }
                $value = $row->value['limit'] ?? null;
                $unlimited = $row->value['unlimited'];
                if (($unlimited && $value !== null) || (! $unlimited && (! is_int($value) || $value < 1 || $value > 1000000))) {
                    return ['terms' => null, 'active' => []];
                }
                $terms['limits'][$kind] = ['configured' => true, 'unlimited' => $unlimited, 'limit' => $value];
            }
            $active[] = self::dto($row);
        }
        $terms['modules'] = array_values($modules);

        return ['terms' => $terms, 'active' => $active];
    }

    public static function dto(CloudLicenseException $row): array
    {
        return ['id' => $row->id, 'revision' => $row->revision, 'source_event_id' => $row->source_event_id, 'previous_id' => $row->previous_id, 'action' => $row->action, 'resource' => $row->resource, 'resource_label' => $row->resource_label, 'value' => $row->value, 'timezone' => $row->timezone, 'starts_at' => $row->starts_at->toISOString(), 'ends_at' => $row->ends_at->toISOString(), 'reason' => $row->reason, 'actor_id' => $row->created_by, 'created_at' => $row->created_at->toISOString()];
    }
}
