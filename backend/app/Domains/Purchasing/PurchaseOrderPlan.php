<?php

namespace App\Domains\Purchasing;

use App\Domains\Operations\Money;
use App\Domains\Sales\SaleTotals;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class PurchaseOrderPlan
{
    public function build(User $actor, array $data): array
    {
        foreach (['purchases.view', 'purchases.manage', 'catalog.costs', 'inventory.view', 'suppliers.view'] as $key) {
            Gate::authorize($key);
        }
        $branch = Branch::findOrFail($data['branch_id']);
        abort_unless($branch->is_active, 409, 'La sucursal esta inactiva.');
        $supplier = Supplier::findOrFail($data['supplier_id']);
        abort_unless($supplier->is_active && $supplier->revision === (int) $data['supplier_revision'], 409, 'El proveedor cambio o esta inactivo. Vuelve a seleccionarlo.');
        $company = $actor->tenant()->firstOrFail();
        abort_unless($company->currency === $data['currency'], 409, 'La moneda de la empresa cambio. Actualiza el contexto.');
        abort_unless(count($data['items']) >= 1 && count($data['items']) <= 50, 422, 'Registra de 1 a 50 insumos.');
        $lines = [];
        $total = '0.0000';
        $seen = [];
        foreach ($data['items'] as $i => $row) {
            $item = InventoryItem::findOrFail($row['inventory_item_id']);
            abort_if(isset($seen[$item->id]), 422, 'Un insumo solo puede aparecer una vez en la orden.');
            $seen[$item->id] = true;
            $quantity = Money::bounded($row['quantity']);
            $cost = Money::bounded($row['unit_cost']);
            abort_unless(bccomp($quantity, '0', 4) > 0, 422, 'La cantidad debe ser positiva.');
            abort_if($item->unit === 'unit' && bccomp($quantity, bcadd($quantity, '0', 0), 4) !== 0, 422, 'Las unidades no admiten fracciones.');
            $amount = SaleTotals::round(bcmul($quantity, $cost, 8));
            $total = Money::bounded(bcadd($total, $amount, 4));
            $lines[] = ['inventory_item_id' => $item->id, 'position' => $i + 1, 'item_name' => $item->name, 'item_code' => $item->code, 'unit' => $item->unit, 'quantity' => $quantity, 'unit_cost' => $cost, 'base_amount' => $amount];
        }
        abort_unless(bccomp($total, '0', 4) > 0, 422, 'El importe base de la orden debe ser positivo.');

        return ['branch_id' => $branch->id, 'supplier_id' => $supplier->id, 'supplier_revision' => $supplier->revision, 'supplier_snapshot' => $supplier->only('code', 'name', 'tax_id', 'contact_name', 'email', 'phone', 'address'), 'currency' => $company->currency, 'base_total' => $total, 'lines' => $lines, 'calculation_version' => 1, 'basis' => 'Importe base cotizado: cantidad por costo unitario, redondeo half-up a dos decimales por linea y suma decimal. Sin impuestos, descuentos, envio ni deuda; no es factura ni recepcion.'];
    }
}
