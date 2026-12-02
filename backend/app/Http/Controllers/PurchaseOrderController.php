<?php

namespace App\Http\Controllers;

use App\Domains\Purchasing\CancelPurchaseOrder;
use App\Domains\Purchasing\CreatePurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderPlan;
use App\Domains\Purchasing\ReceivePurchaseOrder;
use App\Domains\Purchasing\RegisterSupplierPayable;
use App\Domains\Purchasing\SupplierPayableBalance;
use App\Http\Requests\PurchaseOrderCancelRequest;
use App\Http\Requests\PurchaseOrderRequest;
use App\Http\Requests\PurchaseReceiptRequest;
use App\Http\Requests\SupplierPayableRequest;
use App\Models\Branch;
use App\Models\PurchaseOrder;
use App\Models\SupplierPayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class PurchaseOrderController extends Controller
{
    public function payable(PurchaseOrder $purchaseOrder)
    {
        $this->authorizeRead();
        Gate::authorize('payables.view');

        return ['data' => DB::transaction(function () use ($purchaseOrder) {
            $payable = SupplierPayable::where('purchase_order_id', $purchaseOrder->id)->first();

            return $payable ? [...$payable->toArray(), 'balance' => app(SupplierPayableBalance::class)->calculate($payable)] : null;
        })];
    }

    public function registerPayable(SupplierPayableRequest $r, PurchaseOrder $purchaseOrder, RegisterSupplierPayable $service)
    {
        return response()->json(['data' => $service->execute($r->user(), $purchaseOrder, $r->validated())], 201);
    }

    private function authorizeRead(): void
    {
        Gate::authorize('purchases.view');
        Gate::authorize('catalog.costs');
    }

    public function context(Request $r)
    {
        $this->authorizeRead();

        return ['branches' => Branch::orderBy('id')->get(['id', 'name', 'is_active']), 'currency' => $r->user()->tenant()->firstOrFail()->currency];
    }

    public function index(Request $r)
    {
        $this->authorizeRead();
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);

        return JsonResource::collection(PurchaseOrder::where('branch_id', $d['branch_id'])->with('latestEvent')->withCount('lines')->latest('id')->paginate(20)->withQueryString());
    }

    public function show(PurchaseOrder $purchaseOrder, ReceivePurchaseOrder $service)
    {
        $this->authorizeRead();

        return ['data' => DB::transaction(function () use ($purchaseOrder, $service) {
            $order = PurchaseOrder::whereKey($purchaseOrder->id)->with(['lines', 'latestEvent', 'events' => fn ($q) => $q->orderBy('revision')])->firstOrFail();

            return [...$order->toArray(), 'receipt_progress' => array_values($service->progress($order))];
        })];
    }

    public function receiptContext(PurchaseOrder $purchaseOrder, ReceivePurchaseOrder $service)
    {
        return ['data' => $service->context($purchaseOrder)];
    }

    public function receive(PurchaseReceiptRequest $r, PurchaseOrder $purchaseOrder, ReceivePurchaseOrder $service)
    {
        return response()->json(['data' => $service->execute($r->user(), $purchaseOrder, $r->validated())->load('lines.lotReceipt')], 201);
    }

    public function receipts(Request $r, PurchaseOrder $purchaseOrder)
    {
        $this->authorizeRead();
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return JsonResource::collection($purchaseOrder->receipts()->with('lines.lotReceipt')->latest('id')->paginate(20));
    }

    public function cancel(PurchaseOrderCancelRequest $r, PurchaseOrder $purchaseOrder, CancelPurchaseOrder $service)
    {
        return ['data' => $service->execute($r->user(), $purchaseOrder, $r->validated())];
    }

    public function preview(PurchaseOrderRequest $r, PurchaseOrderPlan $plan)
    {
        return ['data' => DB::transaction(fn () => $plan->build($r->user(), $r->validated()))];
    }

    public function store(PurchaseOrderRequest $r, CreatePurchaseOrder $service)
    {
        return response()->json(['data' => $service->execute($r->user(), $r->validated())->load('lines')], 201);
    }
}
