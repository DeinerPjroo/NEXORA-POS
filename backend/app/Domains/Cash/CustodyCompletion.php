<?php

namespace App\Domains\Cash;

use App\Domains\Orders\TransferCourierCash;
use App\Models\Branch;
use App\Models\CourierCashAccount;
use App\Models\CourierCollection;
use App\Models\User;

final class CustodyCompletion
{
    public static function snapshot(User $actor, int $branch, string $kind, int $id, bool $lock = false): array
    {
        TransferCourierCash::authorize();
        Branch::findOrFail($branch);
        $currency = $actor->tenant()->value('currency');
        if ($kind === 'courier_return') {
            $courier = User::where('tenant_id', $actor->tenant_id)->findOrFail($id);
            $query = CourierCashAccount::where('branch_id', $branch)->where('currency', $currency)->where('courier_id', $courier->id);
            $account = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();

            return ['kind' => 'courier_funds', 'resource_id' => $courier->id, 'branch_id' => $branch, 'currency' => $currency, 'revision' => $account->revision, 'pending' => $account->balance, 'label' => $courier->name];
        }
        abort_unless($kind === 'courier_settle', 422, 'Selecciona una operacion de custodia valida.');
        $query = CourierCollection::where('branch_id', $branch)->with('sale', 'payment', 'settlements', 'custodyRefunds');
        $collection = ($lock ? $query->lockForUpdate() : $query)->findOrFail($id);
        abort_unless($collection->sale->currency === $currency, 409, 'La moneda de la rendicion cambio.');

        return ['kind' => 'courier_collection', 'resource_id' => $collection->id, 'branch_id' => $branch, 'currency' => $currency, 'revision' => $collection->revision(), 'pending' => $collection->pending(), 'label' => 'Cobro en reparto #'.$collection->id];
    }

    public static function authorize(User $actor, int $branch, string $currency, array $data): array
    {
        $state = self::snapshot($actor, $branch, $data['completion_custody_kind'], (int) $data['completion_custody_id'], true);
        abort_unless($state['currency'] === $currency && $state['revision'] === (int) $data['completion_custody_revision'] && bccomp($state['pending'], $data['completion_expected_pending'], 4) === 0, 409, 'La custodia cambio. Actualiza antes de abrir.');
        abort_unless(bccomp($state['pending'], '0', 4) > 0 && $data['completion_mode'] === $data['completion_custody_kind'], 409, 'No hay una obligacion pendiente para esta operacion.');
        abort_unless(filter_var($data['completion_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN), 422, 'Confirma el uso exclusivo para esta custodia.');

        return ['schema_version' => 2, 'kind' => $state['kind'], 'resource_id' => $state['resource_id'], 'mode' => $data['completion_mode'], 'revision' => $state['revision'], 'expected_pending' => $state['pending'], 'reason' => $data['completion_reason'], 'authorized_by' => $actor->id, 'authorized_at' => now()->toISOString()];
    }
}
