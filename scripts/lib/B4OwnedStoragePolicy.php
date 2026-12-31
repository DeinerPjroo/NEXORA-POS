<?php

// Pure snapshot validation; measurement remains in the authenticated Node
// supervisor. No database, HTTP entry point or financial authority is created.
final class B4OwnedStoragePolicy
{
    public static function validate(array $snapshot, array $context, int $free): int
    {
        if (($context['storage_policy_version'] ?? 0) !== 2 || ($snapshot['policy_version'] ?? 0) !== 2 || ($snapshot['measurement_complete'] ?? false) !== true || ($snapshot['id'] ?? '') !== ($context['id'] ?? null) || ($snapshot['global_variation_charged'] ?? null) !== false) {
            throw new RuntimeException('Owned storage snapshot identity rejected');
        }
        $additional = $snapshot['conservative_additional'] ?? null;
        $copy = ($context['authorization'] ?? '') === '2c8c6a75-integral10';
        $final = ($context['authorization'] ?? '') === 'bd11b12e-integral10';
        $safePoint = in_array($context['authorization'] ?? '', ['cb9db8bf-integral10', '7b2e09e8-integral10', 'bd11b12e-integral10', '2c8c6a75-integral10'], true);
        $history = $copy ? 2546208768 : ($final ? 2372235264 : (($context['authorization'] ?? '') === '7b2e09e8-integral10' ? 2347565056 : 2199375872));
        if ($safePoint && (! is_int($snapshot['owned'] ?? null) || $snapshot['owned'] < 0 || $additional < $snapshot['owned'] + 20971520 || ($snapshot['cumulative_conservative'] ?? null) !== $context['historical_floor'] + $additional)) {
            throw new RuntimeException('Safe-point checkpoint accounting rejected');
        }
        if ($safePoint && (($snapshot['context_sha'] ?? '') !== ($context['sha'] ?? '') || ! is_int($snapshot['inventory_at'] ?? null) || $snapshot['inventory_at'] > (int) floor(microtime(true) * 1000) || (int) floor(microtime(true) * 1000) - $snapshot['inventory_at'] > 10000 || ($snapshot['reserve'] ?? 0) !== 20971520)) {
            throw new RuntimeException('Safe-point inventory stale or invalid');
        }
        if (! is_int($additional) || $additional < 0 || ($context['historical_floor'] ?? 0) !== ($safePoint ? $history : 2177335296) || ($context['maximum_additional'] ?? 0) !== ($copy ? 335544320 : ($final ? 272629760 : 209715200)) || ($context['cumulative_maximum'] ?? 0) !== ($copy ? 3221225472 : 2684354560)) {
            throw new RuntimeException('Owned storage policy mismatch');
        }
        if ($free < 8589934592 || $additional > $context['maximum_additional'] || $context['cumulative_maximum'] < $context['historical_floor'] + $additional) {
            throw new RuntimeException('Owned or physical storage limit');
        }

        return $additional;
    }
}
