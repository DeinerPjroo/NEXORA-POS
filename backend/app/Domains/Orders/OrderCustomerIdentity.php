<?php

namespace App\Domains\Orders;

use App\Models\Customer;
use Illuminate\Support\Facades\Gate;

final class OrderCustomerIdentity
{
    public function resolve(int $branchId, array $data): array
    {
        if (empty($data['customer_id'])) {
            return ['customer_id' => null, 'customer_snapshot' => null, 'customer_name' => $data['customer_name'] ?? null];
        }
        Gate::authorize('customers.view');
        $customer = Customer::where('branch_id', $branchId)->whereKey($data['customer_id'])->lockForUpdate()->firstOrFail();
        abort_unless($customer->is_active && $customer->revision === (int) ($data['customer_revision'] ?? 0), 409, 'El cliente cambió o está archivado. Vuelve a seleccionarlo en la libreta.');

        return ['customer_id' => $customer->id, 'customer_name' => $customer->name, 'customer_snapshot' => ['version' => 1, 'id' => $customer->id, 'name' => $customer->name, 'revision' => $customer->revision]];
    }
}
