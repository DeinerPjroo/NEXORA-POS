<?php

namespace App\Domains\Sales;

final class PaymentReconciliationContext
{
    public static function instrument(?array $snapshot): ?array
    {
        if ($snapshot === null) {
            return null;
        }
        $safe = array_intersect_key($snapshot, array_flip(['id', 'kind', 'code', 'name', 'currency', 'institution', 'provider', 'identifier_hint', 'device_identifier']));
        if (isset($snapshot['settlement_receiver']) && is_array($snapshot['settlement_receiver'])) {
            $safe['settlement_receiver'] = array_intersect_key($snapshot['settlement_receiver'], array_flip(['id', 'kind', 'code', 'name', 'currency', 'institution', 'identifier_hint']));
        }

        return $safe;
    }
}
