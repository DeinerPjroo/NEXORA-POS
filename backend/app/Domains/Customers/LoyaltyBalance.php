<?php

namespace App\Domains\Customers;

use App\Models\LoyaltyEntry;

final class LoyaltyBalance
{
    public const CREDIT_KINDS = ['earn', 'redeem_return'];

    public function amount(int $customerId, int $branchId): string
    {
        $q = LoyaltyEntry::where('customer_id', $customerId)->where('branch_id', $branchId);
        abort_if((clone $q)->count() > 50000, 422, 'El historial supera el límite de consulta.');
        $balance = '0';
        foreach ($q->orderBy('id')->cursor() as $entry) {
            abort_unless(in_array($entry->kind, ['earn', 'reverse', 'redeem', 'redeem_return'], true), 500, 'Movimiento de puntos no compatible.');
            $balance = in_array($entry->kind, self::CREDIT_KINDS, true) ? bcadd($balance, $entry->points, 0) : bcsub($balance, $entry->points, 0);
        }

        return $balance;
    }
}
