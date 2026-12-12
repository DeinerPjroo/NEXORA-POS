<?php

namespace App\Http\Controllers;

use App\Domains\Sales\SavePaymentInstrument;
use App\Http\Requests\PaymentInstrumentRequest;
use App\Models\Branch;
use App\Models\PaymentInstrument;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

final class PaymentInstrumentController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['for_payment' => ['sometimes', 'boolean'], 'branch_id' => ['required_if:for_payment,1', 'integer', 'min:1'], 'kind' => ['sometimes', Rule::in(['receiver', 'card_terminal'])], 'currency' => ['sometimes', Rule::in(['COP', 'USD', 'EUR'])], 'page' => ['sometimes', 'integer', 'min:1']]);
        $operational = filter_var($data['for_payment'] ?? false, FILTER_VALIDATE_BOOLEAN);
        abort_unless($request->user()->hasPermission($operational ? 'sales.collect' : 'payments.instruments.view'), 403);
        $branch = isset($data['branch_id']) ? Branch::findOrFail($data['branch_id']) : null;
        if ($branch) {
            abort_unless($request->user()->canAccessBranch($branch->id), 403);
        }
        abort_if($operational && ! $branch, 422, 'Selecciona una sucursal.');
        $query = PaymentInstrument::when(isset($data['kind']), fn ($q) => $q->where('kind', $data['kind']))->when(isset($data['currency']), fn ($q) => $q->where('currency', $data['currency']))->when($operational, fn ($q) => $q->where('is_active', true));
        $items = $query->orderBy('name')->get()->filter(function ($item) use ($request, $branch) {
            if ($branch) {
                return $item->permitsBranch($branch->id);
            }
            if ($request->user()->all_branches) {
                return true;
            }
            if ($item->branch_ids === null) {
                return $request->user()->branches()->exists();
            }

            return collect($item->branch_ids)->contains(fn ($id) => $request->user()->canAccessBranch($id));
        })->values();
        $page = (int) ($data['page'] ?? 1);
        $paginator = new LengthAwarePaginator($items->forPage($page, 20)->map(fn ($item) => $this->resource($item, $operational))->values(), $items->count(), 20, $page, ['path' => $request->url()]);

        return response()->json(['data' => $paginator->items(), 'meta' => ['current_page' => $page, 'last_page' => $paginator->lastPage(), 'total' => $paginator->total(), 'per_page' => 20, 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem()]]);
    }

    public function store(PaymentInstrumentRequest $request, SavePaymentInstrument $service)
    {
        return response()->json(['data' => $this->resource($service->execute($request->user(), null, $request->validated()), false)], 201);
    }

    public function update(PaymentInstrumentRequest $request, PaymentInstrument $paymentInstrument, SavePaymentInstrument $service)
    {
        return response()->json(['data' => $this->resource($service->execute($request->user(), $paymentInstrument, $request->validated()), false)]);
    }

    private function resource(PaymentInstrument $item, bool $operational): array
    {
        return $operational ? $item->summary() : [...$item->summary(), 'branch_ids' => $item->branch_ids, 'details' => $item->details, 'settlement_receiver_id' => $item->settlement_receiver_id];
    }
}
