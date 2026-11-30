<?php

namespace App\Domains\Sales;

use App\Models\Sale;

final class SaleProductRevenue
{
    // Reparto analitico de importes PERSISTIDOS. No recotiza ni altera una venta.
    public function items(Sale $sale): array
    {
        $items = $sale->order->items->sortBy('id')->values();
        $unknown = ['complete' => false, 'amounts' => [], 'reason' => 'La venta no conserva informacion suficiente para separar el ingreso neto de productos.'];
        if ($items->isEmpty()) {
            return $unknown;
        }
        $base = $sale->delivery_charge['goods_taxable_base'] ?? $sale->taxable_base;
        if (! $this->money($base) || (bccomp($sale->delivery_fee_total ?? '0', '0', 4) > 0 && ! isset($sale->delivery_charge['goods_taxable_base']))) {
            return $unknown;
        }
        if ($sale->tax_mode === 'product') {
            $rows = $sale->tax_breakdown['items'] ?? null;
            if (! is_array($rows) || count($rows) !== $items->count()) {
                return $unknown;
            }
            $amounts = [];
            $sum = '0.0000';
            foreach ($rows as $row) {
                $id = $row['order_item_id'] ?? null;
                if (! is_int($id) || isset($amounts[$id]) || ! $items->contains('id', $id) || ! $this->money($row['base'] ?? null)) {
                    return $unknown;
                }
                $amounts[$id] = $row['base'];
                $sum = bcadd($sum, $row['base'], 4);
            }
            $tipBase = $sale->tax_breakdown['tip']['base'] ?? '0.0000';
            if (! $this->money($tipBase) || bccomp(bcadd($sum, $tipBase, 4), $base, 4) !== 0) {
                return $unknown;
            }

            return ['complete' => true, 'amounts' => $amounts, 'reason' => null];
        }
        if (! in_array($sale->tax_mode, ['none', 'inclusive', 'exclusive'], true)) {
            return $unknown;
        }
        $goods = bcsub($sale->subtotal, $sale->discount_amount, 4);
        if (bccomp($goods, '0', 4) < 0) {
            return $unknown;
        }
        $tip = $sale->tip_tax_mode === 'included' ? $sale->tip_amount : '0.0000';
        if (bccomp(bcadd($goods, $tip, 4), '0', 4) === 0 && bccomp($base, '0', 4) > 0) {
            return $unknown;
        }
        // La base global ya incluye la extraccion/redondeo del impuesto. Separar propina
        // conserva sus centavos mediante el mismo reparto usado por el motor financiero.
        $parts = CentAllocation::distribute(bcmul($base, '100', 0), [bcmul($goods, '100', 0), bcmul($tip, '100', 0)]);
        $weights = $items->map(fn ($i) => bcmul($i->line_subtotal, '10000', 0))->all();
        $subtotals = CentAllocation::distribute(bcmul($sale->subtotal, '100', 0), $weights);
        $discounts = CentAllocation::distribute(bcmul($sale->discount_amount, '100', 0), $subtotals);
        $netWeights = array_map(fn ($s, $d) => bcsub($s, $d, 0), $subtotals, $discounts);
        if (array_filter($netWeights, fn ($w) => bccomp($w, '0', 0) < 0)) {
            return $unknown;
        }
        if (array_reduce($netWeights, fn ($sum, $w) => bcadd($sum, $w, 0), '0') === '0' && $parts[0] !== '0') {
            return $unknown;
        }
        $net = CentAllocation::distribute($parts[0], $netWeights);
        $amounts = [];
        foreach ($items as $index => $item) {
            $amounts[$item->id] = bcdiv($net[$index], '100', 4);
        }

        return ['complete' => true, 'amounts' => $amounts, 'reason' => null];
    }

    private function money(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,4})?$/D',$value) === 1;
    }
}
