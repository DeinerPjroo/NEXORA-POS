<?php

namespace App\Domains\Identity;

use DomainException;

final class OfflineCommercialPolicy
{
    public static function assertBinding(VerifiedOfflineManifest $manifest, array $expected): void
    {
        OfflineLicenseClaims::keys($expected, ['license_uuid', 'tenant_uuid', 'branch_uuid', 'installation_uuid']);
        foreach ($expected as $key => $value) {
            if (! is_string($value) || ! hash_equals($manifest->claims[$key], $value)) {
                throw new DomainException('Commercial identity does not match this installation.');
            }
        }
    }

    public static function state(VerifiedOfflineManifest $manifest, array $expected, int $now, bool $clockTrusted): array
    {
        self::assertBinding($manifest, $expected);
        $c = $manifest->claims;
        $status = match (true) {
            ! $clockTrusted => 'quarantined',
            $c['status'] === 'revoked' => 'revoked',
            $c['entitlement_kind'] === 'permanent' => 'permanent_not_enabled',
            $c['deployment'] === 'web' => 'web_only',
            $now < $c['not_before'] || $now < $c['issued_at'] => 'scheduled',
            $now >= $c['expires_at'] => 'expired',
            $now >= $c['offline_deadline'] => 'offline_expired',
            default => 'active',
        };

        // This is not an authorization to mutate an existing obligation. Existing
        // domain scopes/permissions and completion contexts remain mandatory.
        return ['status' => $status, 'can_start' => $status === 'active',
            'offline_remaining_seconds' => $status === 'active' ? $c['offline_deadline'] - $now : 0,
            'existing_operations_preserved' => true];
    }

    public static function assertModules(VerifiedOfflineManifest $manifest, array $binding, int $now, bool $clockTrusted, array $modules): void
    {
        if (! self::state($manifest, $binding, $now, $clockTrusted)['can_start']) {
            throw new DomainException('Commercial authorization does not permit new operations.');
        }
        foreach ($modules as $module) {
            if (! is_string($module) || ! in_array($module, $manifest->claims['modules'], true)) {
                throw new DomainException('Commercial module is not included.');
            }
        }
    }

    public static function assertCapacity(VerifiedOfflineManifest $manifest, array $binding, int $now, bool $clockTrusted, string $kind, int $localUsage, int $additional = 1): void
    {
        if (! in_array($kind, OfflineLicenseClaims::limitKinds(), true) || $localUsage < 0 || $localUsage > 1000000 || $additional < 1 || $additional > 1000000 || ! self::state($manifest, $binding, $now, $clockTrusted)['can_start']) {
            throw new DomainException('Offline capacity cannot be expanded.');
        }
        $limit = $manifest->claims['limits'][$kind];
        if (! $limit['configured'] || $localUsage + $additional > $manifest->claims['budgets'][$kind] || (! $limit['unlimited'] && $localUsage + $additional > $limit['limit'])) {
            throw new DomainException('Allocated offline capacity exhausted.');
        }
    }
}
