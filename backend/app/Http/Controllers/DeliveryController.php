<?php

namespace App\Http\Controllers;

use App\Domains\Orders\DeliveryWorkflow;
use App\Domains\Orders\PlanDeliveryPayment;
use App\Domains\Orders\SaveCourierAvailability;
use App\Domains\Orders\SaveDeliveryDeadline;
use App\Domains\Sales\PaymentIndicators;
use App\Http\Requests\CourierAvailabilityRequest;
use App\Http\Requests\DeliveryDeadlineRequest;
use App\Http\Requests\DeliveryPaymentPlanRequest;
use App\Http\Requests\DeliveryStateRequest;
use App\Models\Branch;
use App\Models\CourierAvailability;
use App\Models\DeliveryPolicy;
use App\Models\OrderDelivery;
use App\Models\PaymentMethod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class DeliveryController extends Controller
{
    public function deadlineSettings(Request $request)
    {
        abort_unless($request->user()->can('deliveries.configure'), 403);
        $data = $request->validate(['branch_id' => ['required', 'integer', 'min:1']]);
        Branch::findOrFail($data['branch_id']);
        $policy = DeliveryPolicy::where('branch_id', $data['branch_id'])->first();

        return ['data' => ['revision' => $policy?->deadline_revision ?? 0, 'minutes' => $policy?->deadline_minutes]];
    }

    public function saveDeadline(DeliveryDeadlineRequest $request, SaveDeliveryDeadline $service)
    {
        $policy = $service->execute($request->user(), $request->validated());

        return ['data' => ['revision' => $policy->deadline_revision, 'minutes' => $policy->deadline_minutes]];
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->can('orders.view') && ($request->user()->can('orders.manage') || $request->user()->can('deliveries.operate')), 403);
        $d = $request->validate(['branch_id' => ['required', 'integer'], 'page' => ['sometimes', 'integer', 'min:1'], 'status' => ['nullable', 'in:pending,assigned,out_for_delivery,delivered,cancelled,failed,returned'], 'preparation_status' => ['nullable', 'in:open,preparing,ready,delivered,cancelled'], 'search' => ['nullable', 'string', 'max:100'], 'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'], 'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from']]);
        Branch::findOrFail($d['branch_id']);

        $query = OrderDelivery::where('branch_id', $d['branch_id'])->when(! $request->user()->can('orders.manage'), fn ($q) => $q->where('courier_id', $request->user()->id))->when($d['status'] ?? null, fn ($q, $s) => $q->where('status', $s))->when($d['preparation_status'] ?? null, fn ($q, $s) => $q->whereHas('order', fn ($q) => $q->where('status', $s)));
        $timezone = $request->user()->tenant()->firstOrFail()->timezone;
        if (! empty($d['from'])) {
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $d['from'], $timezone);
            $until = CarbonImmutable::createFromFormat('!Y-m-d', $d['to'], $timezone)->addDay();
            abort_if($from->diffInDays($until) > 366, 422, 'Consulta un periodo de hasta 366 dias.');
            $query->where('created_at', '>=', $from->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'))->where('created_at', '<', $until->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'));
        }
        if (($term = trim($d['search'] ?? '')) !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $query->where(function ($q) use ($term, $pattern) {
                foreach (['recipient_name', 'phone', 'address'] as $column) {
                    $q->orWhereRaw($column." LIKE ? ESCAPE '!'", [$pattern]);
                }
                $q->orWhereHas('courier', fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]));
                if (ctype_digit($term) && strlen($term) <= 18) {
                    $q->orWhere('order_id', $term);
                }
            });
        }
        $counts = (clone $query)->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status')->map(fn ($count) => (int) $count);

        $page = $query->with('order', 'courier', 'events.actor', 'events.courier')->latest('id')->paginate(20);
        $indicators = app(PaymentIndicators::class)->read($request->user(), $page->getCollection()->pluck('order')->filter()->unique('id'));
        foreach ($page as $delivery) {
            if (isset($indicators[$delivery->order_id])) {
                $delivery->order->setAttribute('payment_indicators', $indicators[$delivery->order_id]);
            }
        }

        return JsonResource::collection($page->through(fn ($row) => $this->present($row)))->additional(['summary' => ['scope' => 'filtered_results', 'by_status' => $counts, 'total' => $counts->sum()], 'period' => ['from' => $d['from'] ?? null, 'to' => $d['to'] ?? null, 'timezone' => $timezone, 'basis' => 'delivery_created_at_current_status'], 'generated_at' => now()->toIso8601String()]);
    }

    public function couriers(Request $request)
    {
        abort_unless($request->user()->can('orders.view') && $request->user()->can('orders.manage'), 403);
        $d = $request->validate(['branch_id' => ['required', 'integer']]);
        Branch::findOrFail($d['branch_id']);

        $availability = CourierAvailability::where('branch_id', $d['branch_id'])->get()->keyBy('user_id');

        return ['data' => User::where('tenant_id', $request->user()->tenant_id)->where('is_active', true)->whereHas('role.permissions', fn ($q) => $q->where('key', 'deliveries.operate'))->get()->filter(fn ($u) => $u->canAccessBranch($d['branch_id']))->map(fn ($u) => [...$u->only('id', 'name'), 'availability' => $availability->get($u->id)?->only('available', 'revision', 'updated_at')])->values()];
    }

    public function change(DeliveryStateRequest $request, OrderDelivery $orderDelivery, DeliveryWorkflow $service)
    {
        return ['data' => $this->present($service->change($request->user(), $orderDelivery, $request->validated())->load('order', 'courier', 'events.actor', 'events.courier'))];
    }

    public function availability(CourierAvailabilityRequest $request, int $courier, SaveCourierAvailability $service)
    {
        return ['data' => $service->execute($request->user(), $courier, $request->validated())->only('id', 'branch_id', 'user_id', 'available', 'revision', 'updated_at')];
    }

    public function present(OrderDelivery $d): array
    {
        $d->loadMissing('events.actor', 'events.courier');
        $end = $d->delivered_at;
        if (! $end && in_array($d->status, ['cancelled', 'failed', 'returned'], true)) {
            $end = $d->events->last(fn ($event) => $event->status === $d->status)?->created_at;
        }
        $end ??= now();
        $timing = ['total_minutes' => max(0, (int) $d->created_at->diffInMinutes($end)), 'route_minutes' => $d->out_at ? max(0, (int) $d->out_at->diffInMinutes($end)) : null];
        $timing['deadline_at'] = $d->deadline_at?->toIso8601String();
        $timing['late'] = $d->deadline_at && ! in_array($d->status, ['cancelled', 'failed', 'returned'], true) && $end->greaterThan($d->deadline_at);
        $timing['late_minutes'] = $timing['late'] ? max(0, (int) $d->deadline_at->diffInMinutes($end)) : 0;

        return [...$d->only('payment_expectation', 'id', 'order_id', 'branch_id', 'recipient_name', 'phone', 'address', 'instructions', 'neighborhood', 'location_reference', 'customer_id', 'customer_address_id', 'courier_id', 'status', 'revision', 'out_at', 'delivered_at', 'created_at'), ...($d->order->getAttribute('payment_indicators') !== null ? ['payment_indicators' => $d->order->getAttribute('payment_indicators')] : []), 'timing' => $timing, 'courier_name' => $d->courier?->name, 'preparation_status' => $d->order->status, 'events' => $d->events->map(fn ($e) => [...$e->only('id', 'status', 'reason', 'created_at'), 'actor' => $e->actor?->only('id', 'name'), 'courier' => $e->courier?->only('id', 'name')])];
    }

    public function paymentOptions(Request $request)
    {
        abort_unless($request->user()->can('orders.view') && $request->user()->can('orders.manage'), 403);

        return ['data' => PaymentMethod::where('is_active', true)->orderBy('name')->orderBy('id')->get(['id', 'name', 'kind', 'revision'])];
    }

    public function planPayment(DeliveryPaymentPlanRequest $request, OrderDelivery $orderDelivery, PlanDeliveryPayment $service)
    {
        return ['data' => $this->present($service->execute($request->user(), $orderDelivery, $request->validated())->load('order', 'courier', 'events.actor', 'events.courier'))];
    }
}
