<?php

namespace App\Domains\Inventory;

final class RecipeFraction
{
    public static function make(string $n, string $d = '1'): array
    {
        abort_if(bccomp($d, '0', 0) <= 0 || strlen($n) > 512 || strlen($d) > 512, 422, 'La receta requiere una precision excesiva. Simplifica sus rendimientos.');
        $a = ltrim($n, '-');
        $b = $d;
        while (bccomp($b, '0', 0) !== 0) {
            $r = bcmod($a, $b, 0);
            $a = $b;
            $b = $r;
        }

        return [bcdiv($n, $a, 0), bcdiv($d, $a, 0)];
    }

    public static function decimal(string $quantity): array
    {
        return self::make(bcmul($quantity, '10000', 0), '10000');
    }

    public static function multiply(array $a, array $b): array
    {
        return self::make(bcmul($a[0], $b[0], 0), bcmul($a[1], $b[1], 0));
    }

    public static function add(array $a, array $b): array
    {
        return self::make(bcadd(bcmul($a[0], $b[1], 0), bcmul($b[0], $a[1], 0), 0), bcmul($a[1], $b[1], 0));
    }

    public static function compare(array $a, array $b): int
    {
        return bccomp(bcmul($a[0], $b[1], 0), bcmul($b[0], $a[1], 0), 0);
    }

    public static function consumption(array $f, string $unit): string
    {
        abort_if(self::compare($f, ['0', '1']) < 0, 422, 'La receta produciria un consumo negativo.');
        $scale = $unit === 'unit' ? '1' : '10000';
        $n = bcmul($f[0], $scale, 0);
        $units = bcdiv($n, $f[1], 0);
        $rest = bcmod($n, $f[1], 0);
        abort_if($unit === 'unit' && bccomp($rest, '0', 0) !== 0, 422, 'Las unidades de inventario no admiten fracciones. Revisa la receta.');
        if (bccomp($rest, '0', 0) > 0) {
            $units = bcadd($units, '1', 0);
        }
        $quantity = bcdiv($units, $scale, 4);
        abort_if(bccomp($quantity, '999999999999999.9999', 4) > 0, 422, 'Consumo fuera de rango.');

        return $quantity;
    }
}
