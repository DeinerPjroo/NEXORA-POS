<?php

namespace App\Domains\Cloud;

use App\Domains\Identity\OfflineLicenseClaims;
use DateTimeImmutable;
use DomainException;

final class CloudOfflineSnapshot
{
    // Input is the existing CloudLicense result, including effective exceptions
    // and module dependencies. No plan, price or subscription is created here.
    public static function fromLicense(array $license, array $binding, int $revision, int $now, array $policy): array
    {
        OfflineLicenseClaims::keys($binding, ['license_uuid', 'tenant_uuid', 'branch_uuid', 'installation_uuid']);
        if ($license['mode'] !== 'subscription' || $license['company_status'] !== 'active' || $license['commercial_access_state'] !== 'enabled' || ! in_array($license['coverage_state'], ['active', 'trial', 'grace'], true) || ! $license['terms'] || ! in_array($policy['window_seconds'] ?? null, OfflineLicenseClaims::WINDOWS, true) || ! in_array($policy['deployment'] ?? null, ['web', 'local_cloud'], true)) {
            throw new DomainException('Current Cloud coverage cannot issue an offline authorization.');
        }
        $end = (new DateTimeImmutable($license['source']['ends_at']))->getTimestamp();
        if ($end <= $now || ! is_int($policy['device_limit'] ?? null) || $policy['device_limit'] < 1 || $policy['device_limit'] > 1000000) {
            throw new DomainException('Offline policy and receiver capacity must be explicit.');
        }
        $entitlements = CloudEntitlements::fromLicense($license);
        $modules = array_keys(array_filter($entitlements['modules'], fn ($entry) => $entry['can_start']));
        $capabilities = array_keys(array_filter($entitlements['payment_capabilities'], fn ($entry) => $entry['can_start']));
        sort($modules, SORT_STRING);
        sort($capabilities, SORT_STRING);
        $limits = [];
        foreach (OfflineLicenseClaims::limitKinds() as $kind) {
            $limits[$kind] = $kind === 'device' ? ['configured' => true, 'unlimited' => false, 'limit' => $policy['device_limit']] : ($license['terms']['limits'][$kind] ?? ['configured' => false, 'unlimited' => false, 'limit' => null]);
        }

        return OfflineLicenseClaims::validate([...$binding, 'schema_version' => 1,
            'deployment' => $policy['deployment'], 'entitlement_kind' => 'subscription',
            'contract_uuid' => $license['contract_id'],
            'plan' => ['id' => $license['terms']['plan_id'], 'version_id' => $license['terms']['plan_version_id'], 'name' => $license['terms']['plan_name']],
            'revision' => $revision, 'commercial_revision' => $license['revision'], 'status' => 'active',
            'issued_at' => $now, 'not_before' => $now, 'expires_at' => $end,
            'offline_deadline' => min($end, $now + $policy['window_seconds']), 'offline_window_seconds' => $policy['window_seconds'],
            'modules' => $modules, 'payment_capabilities' => $capabilities, 'limits' => $limits, 'budgets' => $policy['budgets'],
            'renewal' => ['mode' => 'explicit_revision', 'retry_extends' => false], 'revocation' => ['visibility' => 'on_receipt', 'immediate_offline' => false]]);
    }
}
