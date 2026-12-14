<?php

namespace App\Domains\Cash;

use App\Domains\Orders\TransferCourierCash;
use App\Models\CashSession;
use App\Models\CourierCashAccount;
use App\Models\CourierCollection;
use Illuminate\Auth\Access\AuthorizationException;

final class CashCustodySnapshot
{
    public function read(CashSession $session): ?array
    {
        try {
            TransferCourierCash::authorize();
        } catch (AuthorizationException) {
            return null;
        }
        $accounts = CourierCashAccount::where('branch_id', $session->branch_id)->where('currency', $session->currency)->limit(20001)->get(['id', 'balance']);
        $collections = CourierCollection::where('branch_id', $session->branch_id)->whereHas('sale', fn ($q) => $q->where('currency', $session->currency))
            ->withCount('settlements', 'custodyRefunds')->limit(20001)->get();
        abort_if($accounts->count() > 20000 || $collections->count() > 20000 || $collections->sum('settlements_count') + $collections->sum('custody_refunds_count') > 50000, 422, 'La custodia actual supera el limite de consulta; requiere filtros adicionales.');
        $collections->load('payment:id,amount', 'settlements:id,courier_collection_id,amount', 'custodyRefunds:id,courier_collection_id,amount');
        $float = '0.0000';
        $customer = '0.0000';
        $openAccounts = 0;
        $openCollections = 0;
        foreach ($accounts as $account) {
            abort_if(bccomp($account->balance, '0', 4) < 0, 409, 'Revisa el saldo de los fondos en custodia.');
            $float = bcadd($float, $account->balance, 4);
            $openAccounts += bccomp($account->balance, '0', 4) > 0 ? 1 : 0;
        }
        foreach ($collections as $collection) {
            abort_unless($collection->payment, 409, 'Falta el pago original de una custodia.');
            $pending = $collection->pending();
            abort_if(bccomp($pending, '0', 4) < 0, 409, 'Revisa los cobros en custodia y sus entregas.');
            $customer = bcadd($customer, $pending, 4);
            $openCollections += bccomp($pending, '0', 4) > 0 ? 1 : 0;
        }

        return ['basis' => 'branch_current', 'branch_id' => $session->branch_id, 'currency' => $session->currency, 'as_of' => now()->toIso8601String(), 'float_held' => $float, 'accounts_with_float' => $openAccounts, 'customer_cash_pending' => $customer, 'collections_pending' => $openCollections];
    }
}
