<?php

namespace App\Http\Controllers;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Inventory\InventoryOperations;
use App\Http\Requests\InventoryCommandRequest;
use App\Http\Requests\InventoryCountRequest;
use App\Http\Requests\InventoryLotActionRequest;
use App\Http\Requests\InventoryLotReceiptRequest;
use App\Http\Requests\InventoryLotTransferRequest;
use App\Http\Requests\InventoryTransferRequest;
use App\Models\Branch;
use App\Models\InventoryBalance;
use App\Models\InventoryCount;
use App\Models\InventoryItem;
use App\Models\InventoryLotBalance;
use App\Models\InventoryLotEvent;
use App\Models\InventoryLotReceipt;
use App\Models\InventoryMovement;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

final class InventoryController extends Controller
{
    public function countLot(InventoryLotActionRequest $r, InventoryLotReceipt $inventoryLotReceipt, InventoryOperations $s)
    {
        $data = $r->validated();
        $data['branch_id'] = $inventoryLotReceipt->branch_id;
        $data['counted_quantity'] = $data['quantity'];
        $data['confirmed_count'] = $data['confirmed_quantity'];

        return ['data' => $s->count($r->user(), InventoryItem::findOrFail($inventoryLotReceipt->inventory_item_id), $data, $inventoryLotReceipt)];
    }

    public function transferLot(InventoryLotTransferRequest $r, InventoryLotReceipt $inventoryLotReceipt, InventoryOperations $s)
    {
        $data = $r->validated();
        $data['from_branch_id'] = $inventoryLotReceipt->branch_id;
        $data['from_revision'] = $data['revision'];
        $data['from_quantity'] = $data['expected_quantity'];

        return ['data' => $s->transfer($r->user(), InventoryItem::findOrFail($inventoryLotReceipt->inventory_item_id), $data, $inventoryLotReceipt)];
    }

    public function allocateLot(InventoryLotActionRequest $r, InventoryLotReceipt $inventoryLotReceipt, InventoryOperations $s)
    {
        return ['data' => $s->lotStock($r->user(), $inventoryLotReceipt, $r->validated())];
    }

    public function withdrawLot(InventoryLotActionRequest $r, InventoryLotReceipt $inventoryLotReceipt, InventoryOperations $s)
    {
        return ['data' => $s->lotStock($r->user(), $inventoryLotReceipt, $r->validated(), true)];
    }

    public function lotEvents(Request $r, InventoryLotReceipt $inventoryLotReceipt)
    {
        Gate::authorize('inventory.view');
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return JsonResource::collection(InventoryLotEvent::where('inventory_lot_receipt_id', $inventoryLotReceipt->id)->latest('id')->paginate(20));
    }

    public function receiveLot(InventoryLotReceiptRequest $r, InventoryItem $inventoryItem, InventoryOperations $s)
    {
        return ['data' => $s->receiveLot($r->user(), $inventoryItem, $r->validated())];
    }

    public function lotReceipts(Request $r, InventoryItem $inventoryItem)
    {
        Gate::authorize('inventory.view');
        $data = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($data['branch_id']);

        return JsonResource::collection(InventoryLotReceipt::with('lotBalance')->where('branch_id', $data['branch_id'])->where('inventory_item_id', $inventoryItem->id)->latest('id')->paginate(20)->through(function ($receipt) {
            $today = CarbonImmutable::today($receipt->timezone)->format('Y-m-d');
            $date = $receipt->expires_on?->format('Y-m-d');
            $soon = CarbonImmutable::today($receipt->timezone)->addDays(7)->format('Y-m-d');
            $status = $date === null ? 'unknown' : ($date < $today ? 'expired' : ($date === $today ? 'today' : ($date <= $soon ? 'soon' : 'dated')));

            return [...$receipt->toArray(), 'expiry_status' => $status, 'assigned_quantity' => $receipt->lotBalance?->quantity, 'lot_revision' => $receipt->lotBalance?->revision ?? 0];
        }));
    }

    public function count(InventoryCountRequest $r, InventoryItem $inventoryItem, InventoryOperations $s)
    {
        return ['data' => $s->count($r->user(), $inventoryItem, $r->validated())];
    }

    public function counts(Request $r, InventoryItem $inventoryItem)
    {
        Gate::authorize('inventory.view');
        $data = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($data['branch_id']);

        return JsonResource::collection(InventoryCount::where('branch_id', $data['branch_id'])->where('inventory_item_id', $inventoryItem->id)->latest('id')->paginate(20));
    }

    public function balance(Request $r, InventoryItem $inventoryItem)
    {
        Gate::authorize('inventory.view');
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);
        $balance = InventoryBalance::where('branch_id', $d['branch_id'])->where('inventory_item_id', $inventoryItem->id)->first();

        $assigned = InventoryLotBalance::total((int) $d['branch_id'], $inventoryItem->id);

        return ['data' => ['quantity' => $balance?->quantity ?? '0.0000', 'revision' => $balance?->revision ?? 0, 'assigned_quantity' => $assigned, 'unassigned_quantity' => bcsub($balance?->quantity ?? '0', $assigned, 4)]];
    }

    public function transfer(InventoryTransferRequest $r, InventoryItem $inventoryItem, InventoryOperations $s)
    {
        return ['data' => $s->transfer($r->user(), $inventoryItem, $r->validated())];
    }

    public function index(Request $r)
    {
        Gate::authorize('inventory.view');
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100']]);
        Branch::findOrFail($d['branch_id']);

        return JsonResource::collection(InventoryItem::when($d['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [CatalogSearch::pattern($s)])->orWhereRaw("code LIKE ? ESCAPE '!'", [CatalogSearch::pattern($s)])))->with(['balances' => fn ($q) => $q->where('branch_id', $d['branch_id'])])->orderBy('name')->orderBy('id')->paginate(20)->through(fn ($i) => [...$i->only('id', 'name', 'code', 'unit'), 'quantity' => $i->balances->first()?->quantity ?? '0.0000', 'revision' => $i->balances->first()?->revision ?? 0]));
    }

    public function store(InventoryCommandRequest $r, InventoryOperations $s)
    {
        return response()->json(['data' => $s->create($r->user(), $r->validated())], 201);
    }

    public function move(InventoryCommandRequest $r, InventoryItem $inventoryItem, InventoryOperations $s)
    {
        return ['data' => $s->move($r->user(), $inventoryItem, $r->validated())];
    }

    public function history(Request $r, InventoryItem $inventoryItem)
    {
        Gate::authorize('inventory.view');
        $d = $r->validate(['branch_id' => ['required', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1']]);
        Branch::findOrFail($d['branch_id']);

        return JsonResource::collection(InventoryMovement::with('lotReceipt', 'lotEvent')->where('inventory_item_id', $inventoryItem->id)->where('branch_id', $d['branch_id'])->latest('id')->paginate(20));
    }
}
