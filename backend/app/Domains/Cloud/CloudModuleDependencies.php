<?php

namespace App\Domains\Cloud;

use Illuminate\Validation\ValidationException;

final class CloudModuleDependencies
{
    public static function validateNew(array $modules): void
    {
        if (in_array('pos', $modules, true) && ! in_array('cash', $modules, true)) {
            throw ValidationException::withMessages(['modules' => 'Terminal POS debe incluir Caja. Selecciona ambos modulos.']);
        }
    }

    // Operational compatibility only: never rewrite an existing plan, contract or exception.
    public static function effective(?array $terms): ?array
    {
        if ($terms === null) {
            return null;
        }
        $codes = array_column($terms['modules'], 'code');
        if (in_array('pos', $codes, true) && ! in_array('cash', $codes, true)) {
            $terms['modules'][] = ['code' => 'cash', 'label' => CloudModules::AVAILABLE['cash'], 'available_in_application' => true, 'included_by' => 'pos'];
        }

        return $terms;
    }
}
