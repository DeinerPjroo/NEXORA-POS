<?php

namespace App\Http\Controllers;

use App\Domains\Purchasing\RecordSupplierPayment;
use App\Domains\Purchasing\SupplierPayableBalance;
use App\Http\Requests\SupplierPaymentRequest;
use App\Models\CashSession;
use App\Models\PaymentMethod;
use App\Models\SupplierPayable;
use App\Models\SupplierPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

final class SupplierPaymentController extends Controller
{
    public function context(Request $r, SupplierPayable $supplierPayable, SupplierPayableBalance $balance)
    {
        RecordSupplierPayment::authorizePay();
        $cash = $r->user()->can('cash.view') && $r->user()->can('cash.movements');

        return ['data' => DB::transaction(fn () => ['payable' => $supplierPayable, 'balance' => $balance->calculate($supplierPayable), 'methods' => PaymentMethod::where('is_active', true)->when(! $cash, fn ($q) => $q->where('kind', 'non_cash'))->orderBy('id')->get(['id', 'name', 'kind', 'revision']), 'sessions' => $cash ? CashSession::with('register:id,name')->whereHas('register', fn ($q) => $q->where('is_active', true)->whereColumn('cash_registers.active_session_id', 'cash_sessions.id'))->where('branch_id', $supplierPayable->branch_id)->where('currency', $supplierPayable->currency)->where('status', 'open')->where(fn ($q) => $q->whereNull('completion_context')->orWhere(fn ($q) => $q->where('completion_context->schema_version', 2)->where('completion_context->kind', 'supplier_payable')->where('completion_context->resource_id', $supplierPayable->id)->where('completion_context->mode', 'supplier_pay')))->orderBy('id')->get(['id', 'cash_register_id', 'revision', 'currency']) : []])];
    }

    public function index(Request $r, SupplierPayable $supplierPayable)
    {
        RecordSupplierPayment::authorizeRead();
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return DB::transaction(function () use ($supplierPayable) {
            $page = SupplierPayment::where('supplier_payable_id', $supplierPayable->id)->latest('id')->paginate(20);
            $balances = app(SupplierPayableBalance::class)->paymentBalances($page->getCollection());
            $page->through(fn ($payment) => [...$payment->toArray(), ...$balances[$payment->id]]);

            return JsonResource::collection($page);
        });
    }

    public function store(SupplierPaymentRequest $r, SupplierPayable $supplierPayable, RecordSupplierPayment $service)
    {
        return response()->json(['data' => $service->execute($r->user(), $supplierPayable, $r->validated())], 201);
    }
}
