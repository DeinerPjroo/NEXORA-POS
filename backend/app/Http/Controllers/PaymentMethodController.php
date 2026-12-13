<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CloudLicense;
use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Sales\PaymentMethodPolicy;
use App\Domains\Sales\SavePaymentMethod;
use App\Http\Requests\PaymentMethodRequest;
use App\Http\Resources\PaymentMethodResource;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Order;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

final class PaymentMethodController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(collect(['sales.configure', 'sales.collect', 'sales.view'])->contains(fn ($p) => $request->user()->hasPermission($p)), 403);
        $data = $request->validate(['order_id' => ['sometimes', 'integer', 'min:1'], 'branch_id' => ['required_with:channel', 'integer', 'min:1'], 'channel' => ['required_with:branch_id', Rule::in(['dine_in', 'takeaway', 'delivery'])], 'status' => ['sometimes', Rule::in(['active', 'inactive'])], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        $query = PaymentMethod::when(isset($data['status']), fn ($q) => $q->where('is_active', $data['status'] === 'active'));
        if (isset($data['branch_id'])) {
            $branch = Branch::findOrFail($data['branch_id']);
            abort_unless($request->user()->canAccessBranch($branch->id), 403);
            $order = isset($data['order_id']) ? Order::findOrFail($data['order_id']) : null;
            if ($order) {
                abort_unless($order->branch_id === $branch->id && $order->channel === $data['channel'], 409, 'El contexto del pedido cambio.');
            }
            $caps = $order ? CloudPaymentCapabilities::forOrder($order) : CloudPaymentCapabilities::codes(CloudLicense::forCompany($request->user()->tenant_id));
            $methods = $query->get()->filter(function ($method) use ($request, $branch, $data, $caps) {
                if (! PaymentMethodPolicy::available($method, $request->user(), $branch->id, $data['channel'])) {
                    return false;
                }
                if ($method->kind !== 'cash' && ! in_array('manual_electronic', $caps, true)) {
                    return false;
                }
                $config = PaymentMethodPolicy::effective($method);
                $verification = in_array('verification', $caps, true) && $request->user()->hasPermission('payments.verification.request');
                $method->setAttribute('verification_available', $verification);
                if (($config['verification_requirement'] ?? 'off') === 'required' && ! $verification) {
                    return false;
                }
                $evidence = in_array('evidence', $caps, true);
                $method->setAttribute('evidence_available', $evidence);
                $qr = $evidence && in_array('capture_qr', $caps, true);
                $method->setAttribute('capture_qr_available', $qr);
                $devices = $evidence && in_array('capture_devices', $caps, true);
                $method->setAttribute('capture_devices_available', $devices);
                $sourceAvailable = ($config['evidence_upload'] ?? true) || (($config['evidence_qr'] ?? false) && $qr) || (($config['evidence_device'] ?? false) && $devices);
                if (($config['evidence_requirement'] ?? 'off') === 'required' && (! $evidence || ! $sourceAvailable)) {
                    return false;
                }

                $instrument = in_array(($config['instrument_kind'] ?? null) === 'receiver' ? 'receivers' : 'card_terminals', $caps, true);
                $method->setAttribute('instrument_available', $instrument);
                $method->setAttribute('partial_mixed_available', in_array('partial_mixed', $caps, true));
                if (($config['instrument_requirement'] ?? 'off') === 'required' && ! $instrument) {
                    return false;
                }

                return true;
            });
        } else {
            $methods = $query->get();
        }
        $methods = $methods->sortBy(fn ($method) => [PaymentMethodPolicy::effective($method)['sort_order'], ! $method->is_system, $method->name, $method->id])->values();
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['per_page'] ?? 20);

        return PaymentMethodResource::collection(new LengthAwarePaginator($methods->forPage($page, $size)->values(), $methods->count(), $size, $page, ['path' => $request->url()]));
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
