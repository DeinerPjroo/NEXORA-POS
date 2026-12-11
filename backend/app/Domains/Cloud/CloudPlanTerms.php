<?php

namespace App\Domains\Cloud;

final class CloudPlanTerms
{
    public static function assertReady(array $conditions): void
    {
        abort_if($conditions['monthly_price'] === null && $conditions['annual_price'] === null, 422, 'Define al menos un precio; cero debe registrarse explicitamente.');
        abort_if(empty($conditions['modules']), 422, 'Selecciona al menos un modulo.');
        foreach (['branch', 'employee', 'terminal'] as $kind) {
            $limit = $conditions[$kind.'_limit'] ?? null;
            $unlimited = $conditions[$kind.'_unlimited'] ?? false;
            abort_if(($limit === null && ! $unlimited) || ($limit !== null && $unlimited), 422, 'Define cada limite o selecciona sin limite explicitamente.');
        }
    }
}
