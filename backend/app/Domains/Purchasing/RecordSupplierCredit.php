<?php

namespace App\Domains\Purchasing;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Operations\Money;
use App\Models\Branch;
use App\Models\SupplierCredit;
use App\Models\SupplierPayable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class RecordSupplierCredit
{
    public static function authorize(): void
    {
        RecordSupplierPayment::authorizeRead();
        Gate::authorize('payables.adjust');
    }

    public function execute(User $actor, SupplierPayable $payable, array $data): SupplierCredit
    {
        self::authorize();
        SupplierPayable::findOrFail($payable->id);

        return app(IdempotentOperation::class)->run($actor, 'supplier.credit.'.$payable->id, $data, SupplierCredit::class, function ($data) use ($actor, $payable) {
            $payable = SupplierPayable::whereKey($payable->id)->lockForUpdate()->firstOrFail();
            abort_unless(Branch::findOrFail($payable->branch_id)->is_active, 409, 'La sucursal esta inactiva.');
            $balance = app(SupplierPayableBalance::class)->calculate($payable);
            abort_unless($balance['revision'] === (int) $data['revision'] && bccomp($balance['due'], $data['expected_due'], 4) === 0, 409, 'El saldo cambio. Actualiza el documento antes de ajustar.');
            $company = $actor->tenant()->firstOrFail();
            abort_unless($company->currency === $payable->currency && $data['currency'] === $payable->currency && $company->timezone === $data['expected_timezone'], 409, 'La moneda o zona de registro cambio.');
            $amount = Money::bounded($data['amount']);
            abort_unless(bccomp($amount, '0', 4) > 0 && bccomp($amount, bcadd($amount, '0', 2), 4) === 0 && bccomp($amount, $balance['due'], 4) <= 0, 422, 'El ajuste debe tener centavos exactos y no superar el saldo pendiente.');
            abort_unless(filter_var($data['confirmed_credit'], FILTER_VALIDATE_BOOLEAN), 422, 'Confirma la nota y la reduccion documentada de deuda.');
            $number = trim($data['document_number']);
            abort_if($number === '', 422, 'Indica el numero de nota del proveedor.');
            $key = hash('sha256', mb_strtoupper($number, 'UTF-8'));
            abort_if(DB::table('supplier_credits')->where('tenant_id', $actor->tenant_id)->where('supplier_id', $payable->supplier_id)->where('document_key', $key)->exists(), 409, 'Esta nota del proveedor ya fue registrada.');
            $credit = SupplierCredit::create(['branch_id' => $payable->branch_id, 'supplier_id' => $payable->supplier_id, 'supplier_payable_id' => $payable->id, 'actor_id' => $actor->id, 'revision' => $balance['revision'] + 1, 'document_number' => $number, 'document_key' => $key, 'document_date' => $data['document_date'], 'timezone' => $company->timezone, 'currency' => $payable->currency, 'amount' => $amount, 'balance_after' => bcsub($balance['due'], $amount, 4), 'reason' => $data['reason'], 'confirmed_credit' => true, 'created_at' => now()]);
            Audit::record('supplier.credit.recorded', 'Se registro una reduccion documentada de deuda sin movimiento de dinero ni inventario.', $actor, ['supplier_credit_id' => $credit->id, 'supplier_payable_id' => $payable->id, 'reason' => $data['reason']]);

            return $credit;
        });
    }
}
