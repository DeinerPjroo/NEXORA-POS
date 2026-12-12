<?php

namespace App\Http\Controllers;

use App\Domains\Sales\SavePaymentMethod;
use App\Http\Requests\PaymentMethodRequest;
use App\Http\Resources\PaymentMethodResource;
use App\Models\AuditLog;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PaymentMethodController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(collect(['sales.configure', 'sales.collect', 'sales.view'])->contains(fn ($p) => $request->user()->hasPermission($p)), 403);
        $data = $request->validate(['status' => ['sometimes', Rule::in(['active', 'inactive'])], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        return PaymentMethodResource::collection(PaymentMethod::when(isset($data['status']), fn ($q) => $q->where('is_active', $data['status'] === 'active'))->orderByDesc('is_system')->orderBy('name')->orderBy('id')->paginate($data['per_page'] ?? 20));
    }

    public function history(Request $request, PaymentMethod $paymentMethod)
    {
        abort_unless($request->user()->hasPermission('sales.configure'), 403);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $history = AuditLog::whereIn('action', ['payment-method.created', 'payment-method.updated'])->where('metadata->payment_method_id', $paymentMethod->id)->orderByDesc('id')->paginate(20, ['id', 'actor_id', 'action', 'metadata', 'created_at']);
        $history->through(fn ($entry) => ['id' => $entry->id, 'actor_id' => $entry->actor_id, 'action' => $entry->action, 'created_at' => $entry->created_at, 'configuration' => $entry->metadata['configuration'] ?? null, 'previous_configuration' => $entry->metadata['previous_configuration'] ?? null]);

        return response()->json(['data' => $history->items(), 'meta' => ['current_page' => $history->currentPage(), 'last_page' => $history->lastPage(), 'per_page' => $history->perPage(), 'from' => $history->firstItem(), 'to' => $history->lastItem(), 'total' => $history->total()]]);
    }

    public function store(PaymentMethodRequest $request, SavePaymentMethod $service)
    {
        return (new PaymentMethodResource($service->create($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function update(PaymentMethodRequest $request, PaymentMethod $paymentMethod, SavePaymentMethod $service)
    {
        return new PaymentMethodResource($service->update($request->user(), $paymentMethod, $request->validated()));
    }
}
