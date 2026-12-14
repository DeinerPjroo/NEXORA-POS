<?php

namespace App\Domains\Sales;

use App\Models\PaymentVerificationRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PaymentIndicators
{
    // Only operational counts/statuses: never references, identities, commands or evidence.
    public function read(User $actor, Collection $orders): array
    {
        if (! $actor->can('orders.view') || ! ($actor->can('sales.view') || $actor->can('sales.collect') || $actor->can('payments.verification.view'))) {
            return [];
        }
        abort_if($orders->count() > 2000, 422, 'La consulta supera 2000 pedidos.');
        if ($orders->isEmpty()) {
            return [];
        }

        return DB::transaction(function () use ($orders) {
            $ids = $orders->pluck('id')->all();
            $pending = PaymentVerificationRequest::whereIn('order_id', $ids)->where('status', 'pending')->selectRaw('order_id, COUNT(*) as pending_count')->groupBy('order_id')->get()->keyBy('order_id');
            $latest = PaymentVerificationRequest::whereIn('order_id', $ids)->selectRaw('MAX(id) as id')->groupBy('order_id');
            $last = PaymentVerificationRequest::whereIn('id', $latest)->get(['order_id', 'status'])->keyBy('order_id');

            return $orders->mapWithKeys(fn ($order) => [$order->id => ['pending_count' => (int) ($pending->get($order->id)?->pending_count ?? 0), 'latest_request_status' => $last->get($order->id)?->status]])->all();
        });
    }
}
