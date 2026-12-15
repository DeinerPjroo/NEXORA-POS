<?php

namespace App\Http\Controllers;

use App\Domains\Purchasing\RecordSupplierPayment;
use App\Domains\Purchasing\RecoverSupplierPayment;
use App\Domains\Purchasing\SupplierPayableBalance;
use App\Http\Requests\SupplierRecoveryRequest;
use App\Models\CashSession;
use App\Models\SupplierPayable;
use App\Models\SupplierPayment;
use App\Models\SupplierRecovery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SupplierRecoveryController extends Controller
{
    public function context(SupplierPayment $supplierPayment, SupplierPayableBalance $balances)
    {
        RecoverSupplierPayment::authorize();
        if ($supplierPayment->method_kind === 'cash') {
            Gate::authorize('cash.view');
            Gate::authorize('cash.movements');
        }

        return ['data' => DB::transaction(function () use ($supplierPayment, $balances) {
            $payable = SupplierPayable::findOrFail($supplierPayment->supplier_payable_id);

            return ['payment' => $supplierPayment, 'balance' => $balances->calculate($payable), 'remaining' => $balances->paymentBalance($supplierPayment), 'sessions' => $supplierPayment->method_kind === 'cash' ? CashSession::with('register:id,name')->whereHas('register', fn ($q) => $q->where('is_active', true)->whereColumn('cash_registers.active_session_id', 'cash_sessions.id'))->where('branch_id', $payable->branch_id)->where('currency', $payable->currency)->where('status', 'open')->where(fn ($q) => $q->whereNull('completion_context')->orWhere(fn ($q) => $q->where('completion_context->schema_version', 2)->where('completion_context->kind', 'supplier_payment')->where('completion_context->resource_id', $supplierPayment->id)->where('completion_context->mode', 'supplier_recover')))->orderBy('id')->get(['id', 'cash_register_id', 'revision']) : []];
        })];
    }

    public function index(Request $r, SupplierPayment $supplierPayment)
    {
        RecordSupplierPayment::authorizeRead();
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return JsonResource::collection(SupplierRecovery::where('supplier_payment_id', $supplierPayment->id)->latest('id')->paginate(20));
    }

    public function store(SupplierRecoveryRequest $r, SupplierPayment $supplierPayment, RecoverSupplierPayment $service)
    {
        return response()->json(['data' => $service->execute($r->user(), $supplierPayment, $r->validated())], 201);
    }
}
