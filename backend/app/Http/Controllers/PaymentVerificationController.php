<?php

namespace App\Http\Controllers;

use App\Domains\Sales\CapturePublicUrl;
use App\Domains\Sales\PaymentVerificationGuard;
use App\Domains\Sales\PaymentVerificationService;
use App\Http\Requests\AddPaymentsRequest;
use App\Http\Requests\SaleCommandRequest;
use App\Http\Resources\SaleResource;
use App\Models\Order;
use App\Models\PaymentVerificationRequest;
use App\Models\Sale;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PaymentVerificationController extends Controller
{
    public function reservations(Request $request, Order $order)
    {
        abort_unless($request->user()->hasPermission('sales.collect'), 403);
        $snapshot = PaymentVerificationGuard::reservations($order->id);
        abort_if($snapshot['requests']->contains(fn ($r) => $r->currency !== $order->currency), 409, 'Revisa la moneda del pedido y sus solicitudes.');

        return response()->json(['data' => ['pending_count' => $snapshot['requests']->count(), 'reserved_amount' => $snapshot['amount'], 'currency' => $order->currency,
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
