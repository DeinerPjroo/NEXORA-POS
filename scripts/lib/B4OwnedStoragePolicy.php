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
        if (! is_int($additional) || $additional < 0 || ($context['historical_floor'] ?? 0) !== 2177335296 || ($context['maximum_additional'] ?? 0) !== 209715200 || ($context['cumulative_maximum'] ?? 0) !== 2684354560) {
            throw new RuntimeException('Owned storage policy mismatch');
        }
        if ($free < 8589934592 || $additional > $context['maximum_additional'] || $context['cumulative_maximum'] < $context['historical_floor'] + $additional) {
            throw new RuntimeException('Owned or physical storage limit');
        }

        return $additional;
    }
}
