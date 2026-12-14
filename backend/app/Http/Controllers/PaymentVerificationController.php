<?php

namespace App\Http\Controllers;

use App\Domains\Sales\CapturePublicUrl;
use App\Domains\Sales\PaymentVerificationGuard;
use App\Domains\Sales\PaymentVerificationService;
use App\Http\Requests\AddPaymentsRequest;
use App\Http\Requests\SaleCommandRequest;
use App\Http\Resources\SaleResource;
use App\Models\Branch;
use App\Models\Order;
use App\Models\PaymentVerificationEvent;
use App\Models\PaymentVerificationRequest;
use App\Models\Sale;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class PaymentVerificationController extends Controller
{
    public function updates(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor->can('payments.verification.view') || $actor->can('payments.verification.request'), 403);
        $data = $request->validate(['branch_id' => ['required', 'integer', 'min:1'], 'cursor' => ['sometimes', 'integer', 'min:0']]);
        Branch::findOrFail($data['branch_id']);
        $roots = PaymentVerificationRequest::where('branch_id', $data['branch_id'])->when(! $actor->can('payments.verification.view'), fn ($q) => $q->where('created_by', $actor->id));

        return DB::transaction(function () use ($roots, $data) {
            $events = PaymentVerificationEvent::whereIn('request_id', (clone $roots)->select('id'));
            $cursor = $data['cursor'] ?? (int) (clone $events)->max('id');
            $rows = (clone $events)->where('id', '>', $cursor)->orderBy('id')->limit(21)->get(['id', 'request_id', 'action', 'created_at']);
            $more = $rows->count() > 20;
            $rows = $rows->take(20);
            $orders = (clone $roots)->whereIn('id', $rows->pluck('request_id'))->pluck('order_id', 'id');

            return response()->json(['data' => $rows->map(fn ($event) => ['id' => $event->id, 'request_id' => $event->request_id, 'order_id' => $orders[$event->request_id], 'action' => $event->action, 'created_at' => $event->created_at]), 'cursor' => (int) ($rows->last()?->id ?? $cursor), 'has_more' => $more, 'pending_count' => (clone $roots)->where('status', 'pending')->count()])->header('Cache-Control', 'private, no-store');
        });
    }

    public function reservations(Request $request, Order $order)
    {
        abort_unless($request->user()->hasPermission('sales.collect'), 403);
        $snapshot = PaymentVerificationGuard::reservations($order->id);
        abort_if($snapshot['requests']->contains(fn ($r) => $r->currency !== $order->currency), 409, 'Revisa la moneda del pedido y sus solicitudes.');

        return response()->json(['data' => ['pending_count' => $snapshot['requests']->count(), 'reserved_amount' => $snapshot['amount'], 'reserved_tip_amount' => $snapshot['tip'], 'currency' => $order->currency,
            'initial_pending' => $snapshot['requests']->contains(fn ($r) => $r->source_mode === 'collect'),
            'accounts' => collect($snapshot['accounts'])->map(fn ($amount, $id) => ['account_id' => (int) $id, 'amount' => $amount])->values()]])->header('Cache-Control', 'private, no-store');
    }

    public function mobileEntry(Request $request)
    {
        abort_unless($request->user()->hasPermission('payments.verification.view'), 403);
        $url = CapturePublicUrl::base().'/ventas/verificaciones';
        $svg = (new Writer(new ImageRenderer(new RendererStyle(320, 4), new SvgImageBackEnd)))->writeString($url);

        return response()->json(['data' => ['url' => $url, 'svg' => $svg]])->header('Cache-Control', 'no-store, private');
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->hasPermission('payments.verification.view') || $request->user()->hasPermission('payments.verification.request'), 403);
        $data = $request->validate(['branch_id' => ['sometimes', 'integer', 'min:1'], 'order_id' => ['sometimes', 'integer', 'min:1'], 'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'cancelled', 'all'])], 'page' => ['sometimes', 'integer', 'min:1']]);
        $query = PaymentVerificationRequest::query();
        if (! $request->user()->hasPermission('payments.verification.view')) {
            $query->where('created_by', $request->user()->id);
        }
        foreach (['branch_id', 'order_id'] as $key) {
            if (isset($data[$key])) {
                $query->where($key, $data[$key]);
            }
        }
        if (($data['status'] ?? 'pending') !== 'all') {
            $query->where('status', $data['status'] ?? 'pending');
        }
        $page = $query->orderByDesc('id')->paginate(20);

        return ['data' => $page->getCollection()->map(fn ($r) => $this->dto($r))->values(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => 20, 'from' => $page->firstItem(), 'to' => $page->lastItem()]];
    }

    public function show(Request $request, PaymentVerificationRequest $paymentVerification)
    {
        abort_unless($request->user()->hasPermission('payments.verification.view') || ($request->user()->hasPermission('payments.verification.request') && $paymentVerification->created_by === $request->user()->id), 403);

        return ['data' => [...$this->dto($paymentVerification), 'events' => $paymentVerification->events()->get(['action', 'revision', 'actor_id', 'reason', 'details', 'created_at'])], 'sale' => $paymentVerification->status === 'approved' && ($request->user()->hasPermission('sales.collect') || $request->user()->hasPermission('sales.view')) ? new SaleResource(Sale::findOrFail($paymentVerification->resolved_sale_id)->load('payment', 'refund', 'payments', 'refunds', 'accounts', 'order.items')) : null];
    }

    public function collect(SaleCommandRequest $request, Order $order, PaymentVerificationService $service)
    {
        return response()->json(['data' => $this->dto($service->create($request->user(), $order, $request->validated()))], 201);
    }

    public function add(AddPaymentsRequest $request, Sale $sale, PaymentVerificationService $service)
    {
        return response()->json(['data' => $this->dto($service->create($request->user(), $sale->order, $request->validated(), $sale))], 201);
    }

    public function resolve(Request $request, PaymentVerificationRequest $paymentVerification, PaymentVerificationService $service)
    {
        $data = $request->validate(['idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'action' => ['required', Rule::in(['approve', 'reject', 'cancel'])], 'reason' => [Rule::requiredIf(fn () => $request->input('action') !== 'approve'), 'nullable', 'string', 'min:3', 'max:300'], 'tenant_id' => ['prohibited']]);

        return ['data' => $this->dto($service->resolve($request->user(), $paymentVerification, $data))];
    }

    private function dto(PaymentVerificationRequest $request): array
    {
        return $request->only('id', 'public_id', 'branch_id', 'order_id', 'sale_id', 'resolved_sale_id', 'cash_session_id', 'created_by', 'resolved_by', 'source_mode', 'status', 'revision', 'amount', 'currency', 'summary', 'created_at', 'resolved_at');
    }
}
