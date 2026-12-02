<?php

namespace App\Domains\Purchasing;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Operations\Money;
use App\Models\Branch;
use App\Models\PurchaseOrder;
use App\Models\SupplierPayable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class RegisterSupplierPayable
{
    public function execute(User $actor, PurchaseOrder $order, array $data): SupplierPayable
    {
        foreach (['purchases.view', 'catalog.costs', 'payables.view', 'payables.manage'] as $permission) {
            Gate::authorize($permission);
        }
        PurchaseOrder::findOrFail($order->id);

        return app(IdempotentOperation::class)->run($actor, 'purchase.payable.register.'.$order->id, $data, SupplierPayable::class, function ($data) use ($actor, $order) {
            $order = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless(Branch::findOrFail($order->branch_id)->is_active, 409, 'La sucursal esta inactiva.');
            abort_unless($order->state_revision === (int) $data['revision'], 409, 'La orden cambio. Actualiza el detalle.');
            abort_unless(in_array($order->status, ['partially_received', 'received'], true), 409, 'Registra primero una recepcion fisica de esta compra.');
            $company = $actor->tenant()->firstOrFail();
            abort_unless($company->currency === $data['currency'] && $order->currency === $data['currency'] && $company->timezone === $data['expected_timezone'], 409, 'La moneda o zona de registro cambio. Actualiza el detalle.');
            abort_unless(filter_var($data['confirmed_document'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma el documento y su importe.');
            $amount = Money::bounded($data['amount']);
            abort_unless(bccomp($amount, '0', 4) > 0 && bccomp($amount, bcadd($amount, '0', 2), 4) === 0, 422, 'El importe debe ser positivo y tener como maximo dos decimales.');
            abort_unless($data['due_on'] >= $data['document_date'], 422, 'El vencimiento no puede ser anterior al documento.');
            $number = trim($data['document_number']);
            abort_if($number === '', 422, 'Indica el numero de documento del proveedor.');
            $key = hash('sha256', mb_strtoupper($number, 'UTF-8'));
            // Detectar duplicados en toda la empresa, sin revelar sucursales ni registros ajenos.
            abort_if(DB::table('supplier_payables')->where('tenant_id', $actor->tenant_id)->where(fn ($q) => $q->where('purchase_order_id', $order->id)->orWhere(fn ($q) => $q->where('supplier_id', $order->supplier_id)->where('document_key', $key)))->exists(), 409, 'La compra o el documento ya tiene una cuenta por pagar registrada.');
            $payable = SupplierPayable::create(['branch_id' => $order->branch_id, 'supplier_id' => $order->supplier_id, 'purchase_order_id' => $order->id, 'actor_id' => $actor->id, 'order_revision' => $order->state_revision, 'revision' => 1, 'document_number' => $number, 'document_key' => $key, 'document_date' => $data['document_date'], 'due_on' => $data['due_on'], 'timezone' => $company->timezone, 'currency' => $order->currency, 'amount' => $amount, 'supplier_snapshot' => $order->supplier_snapshot, 'reason' => $data['reason'], 'confirmed_document' => true, 'created_at' => now()]);
            Audit::record('purchase.payable.registered', 'Se registro deuda documentada de proveedor, sin movimiento de inventario ni pago.', $actor, ['payable_id' => $payable->id, 'purchase_order_id' => $order->id, 'reason' => $data['reason']]);

            return $payable;
        });
    }
}
