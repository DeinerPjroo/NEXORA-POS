<?php

namespace App\Domains\Purchasing;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class SaveSupplier
{
    public function execute(User $actor, array $data, ?Supplier $supplier = null): Supplier
    {
        Gate::authorize('suppliers.view');
        Gate::authorize('suppliers.manage');
        if ($supplier) {
            Supplier::findOrFail($supplier->id);
        }

        return app(IdempotentOperation::class)->run($actor, 'supplier.save.'.($supplier?->id ?? 'new'), $data, Supplier::class, function ($data) use ($actor, $supplier) {
            $supplier = $supplier ? Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail() : new Supplier;
            $created = ! $supplier->exists;
            abort_unless(($created ? 0 : $supplier->revision) === (int) $data['revision'], 409, 'El proveedor cambió. Actualiza antes de guardar.');
            abort_if(Supplier::where('code', $data['code'])->when(! $created, fn ($q) => $q->whereKeyNot($supplier->id))->exists(), 409, 'El código ya pertenece a un proveedor, incluso si está inactivo.');
            $supplier->fill(collect($data)->only(['code', 'name', 'tax_id', 'contact_name', 'email', 'phone', 'address', 'notes', 'is_active'])->all());
            $supplier->revision = $created ? 1 : $supplier->revision + 1;
            $supplier->save();
            Audit::record($created ? 'supplier.created' : 'supplier.updated', 'Se registró un cambio del directorio de proveedores.', $actor, ['supplier_id' => $supplier->id, 'revision' => $supplier->revision, 'is_active' => $supplier->is_active, 'reason' => $data['reason']]);

            return $supplier;
        });
    }
}
