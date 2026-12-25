<?php

namespace App\Domains\Identity;

use App\Domains\Cloud\CloudModules;
use App\Domains\Cloud\CloudPaymentCapabilities;
use InvalidArgumentException;

final class OfflineLicenseClaims
{
    public const WINDOWS = [86400, 259200, 604800, 1296000, 2592000];

    public static function limitKinds(): array
    {
        return ['branch', 'employee', 'terminal', 'device', ...array_keys(CloudPaymentCapabilities::LIMITS)];
    }

    public static function validate(array $c): array
    {
        self::keys($c, ['schema_version', 'license_uuid', 'tenant_uuid', 'branch_uuid', 'installation_uuid', 'deployment', 'entitlement_kind', 'contract_uuid', 'plan', 'revision', 'commercial_revision', 'status', 'issued_at', 'not_before', 'expires_at', 'offline_deadline', 'offline_window_seconds', 'modules', 'payment_capabilities', 'limits', 'budgets', 'renewal', 'revocation']);
        self::require(($c['schema_version'] ?? null) === 1, 'Unknown commercial schema.');
        foreach (['license_uuid', 'tenant_uuid', 'branch_uuid', 'installation_uuid', 'contract_uuid'] as $key) {
            self::require(is_string($c[$key]) && preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/', $c[$key]), 'Invalid commercial identity.');
        }
        self::require(in_array($c['deployment'], ['web', 'local_cloud', 'local_permanent'], true) && in_array($c['entitlement_kind'], ['subscription', 'permanent'], true), 'Unknown commercial modality.');
        self::require(($c['deployment'] === 'local_permanent') === ($c['entitlement_kind'] === 'permanent'), 'Inconsistent permanent modality.');
        foreach (['revision', 'commercial_revision'] as $key) {
            self::require(is_int($c[$key]) && $c[$key] >= 1 && $c[$key] <= 2000000000, 'Invalid commercial revision.');
        }
        self::require(is_array($c['plan']), 'Invalid plan.');
        self::keys($c['plan'], ['id', 'version_id', 'name']);
        self::require(is_int($c['plan']['id']) && $c['plan']['id'] > 0 && is_int($c['plan']['version_id']) && $c['plan']['version_id'] > 0 && is_string($c['plan']['name']) && strlen($c['plan']['name']) <= 200 && $c['plan']['name'] !== '', 'Invalid plan reference.');
        self::require(in_array($c['status'], ['active', 'revoked'], true), 'Unknown commercial state.');
        foreach (['issued_at', 'not_before', 'offline_deadline'] as $key) {
            self::require(is_int($c[$key]) && $c[$key] > 0 && $c[$key] <= 9007199254740991, 'Invalid commercial time.');
        }
        self::require(in_array($c['offline_window_seconds'], self::WINDOWS, true), 'Offline policy must be explicit.');
        self::require($c['not_before'] <= $c['issued_at'] && $c['offline_deadline'] >= $c['issued_at'] && $c['offline_deadline'] <= $c['issued_at'] + $c['offline_window_seconds'], 'Invalid offline deadline.');
        if ($c['entitlement_kind'] === 'permanent') {
            self::require($c['expires_at'] === null, 'Permanent is not an expired subscription.');
        } else {
            self::require(is_int($c['expires_at']) && $c['expires_at'] >= $c['issued_at'] && $c['offline_deadline'] <= $c['expires_at'], 'Invalid subscription validity.');
        }
        self::codes($c['modules'], array_keys(CloudModules::AVAILABLE));
        self::codes($c['payment_capabilities'], array_keys(CloudPaymentCapabilities::AVAILABLE));
        self::require(is_array($c['limits']) && is_array($c['budgets']), 'Invalid offline capacities.');
        self::keys($c['limits'], self::limitKinds());
        self::keys($c['budgets'], self::limitKinds());
        foreach (self::limitKinds() as $kind) {
            $limit = $c['limits'][$kind];
            self::require(is_array($limit), 'Invalid capacity.');
            self::keys($limit, ['configured', 'unlimited', 'limit']);
            self::require(is_bool($limit['configured']) && is_bool($limit['unlimited']), 'Invalid capacity flags.');
            self::require(! $limit['configured'] ? (! $limit['unlimited'] && $limit['limit'] === null) : ($limit['unlimited'] ? $limit['limit'] === null : (is_int($limit['limit']) && $limit['limit'] >= 1 && $limit['limit'] <= 1000000)), 'Invalid capacity limit.');
            $budget = $c['budgets'][$kind];
            self::require(is_int($budget) && $budget >= 0 && $budget <= 1000000 && ($limit['configured'] || $budget === 0) && ($limit['unlimited'] || $limit['limit'] === null || $budget <= $limit['limit']), 'Offline budget exceeds its entitlement.');
        }
        self::require($c['renewal'] === ['mode' => 'explicit_revision', 'retry_extends' => false] || $c['renewal'] === ['retry_extends' => false, 'mode' => 'explicit_revision'], 'Unknown renewal policy.');
        self::require(is_array($c['revocation']), 'Invalid revocation policy.');
        self::keys($c['revocation'], ['visibility', 'immediate_offline']);
        self::require($c['revocation']['visibility'] === 'on_receipt' && $c['revocation']['immediate_offline'] === false, 'Cannot promise immediate remote revocation while offline.');
        // POS/Caja dependency is inherited from Cloud, never relaxed locally.
        self::require(! in_array('pos', $c['modules'], true) || in_array('cash', $c['modules'], true), 'POS requires Caja.');
        OfflineCanonicalJson::encode($c);

        return $c;
    }

    private static function codes(mixed $codes, array $catalog): void
    {
        self::require(is_array($codes) && array_is_list($codes) && count($codes) === count(array_unique($codes, SORT_REGULAR)), 'Invalid commercial code list.');
        foreach ($codes as $code) {
            self::require(is_string($code) && in_array($code, $catalog, true), 'Unknown commercial code.');
        }
        $sorted = $codes;
        sort($sorted, SORT_STRING);
        self::require($codes === $sorted, 'Commercial codes must be ordered.');
    }

    public static function keys(array $data, array $keys): void
    {
        $actual = array_keys($data);
        sort($actual);
        sort($keys);
        self::require($actual === $keys, 'Unknown or missing commercial fields.');
    }

    private static function require(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
