<?php

namespace App\Domains\Dining;

use App\Domains\Sales\PaymentIndicators;
use App\Domains\Sales\SaleBalance;
use App\Domains\Sales\SaleTotals;
use App\Models\DiningRoom;
use App\Models\DiningSessionTable;
use App\Models\KitchenTicket;
use App\Models\Order;
use App\Models\Sale;
use App\Models\SalesSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class TableOverview
{
    public function read(User $actor, DiningRoom $room, bool $history): array
    {
        return DB::transaction(function () use ($actor, $room, $history) {
            $tables = $room->diningTables()->orderBy('id')->limit(501)->get();
            abort_if($tables->count() > 500, 422, 'El salon supera 500 mesas.');
            $members = DiningSessionTable::whereIn('dining_table_id', $tables->modelKeys())->whereNull('released_at')->with('session.waiter')->get()->keyBy('dining_table_id');
            $past = collect();
            if ($history && $actor->can('orders.view')) {
                $last = DiningSessionTable::whereIn('dining_table_id', $tables->modelKeys())->whereNotNull('released_at')->whereHas('session', fn ($q) => $q->where('status', 'closed'))->selectRaw('MAX(id) as id')->groupBy('dining_table_id');
                $past = DiningSessionTable::whereIn('id', $last)->with('session.waiter')->get()->keyBy('dining_table_id');
            }
            // Collection merge keyed by table must not replace an active attention with its history.
            $sessions = $members->values()->concat($past->values())->pluck('session')->filter()->unique('id');
            $orders = Order::whereIn('dining_session_id', $sessions->pluck('id')->all())->orderBy('id')->limit(2001)->get();
            abort_if($orders->count() > 2000, 422, 'La consulta supera 2000 pedidos.');
            $sales = Sale::whereIn('order_id', $orders->modelKeys())->withCount('payments', 'refunds')->get();
            abort_if($sales->sum('payments_count') + $sales->sum('refunds_count') > 50000, 422, 'La consulta supera 50000 movimientos.');
            $sales->load('payments', 'refunds');
            $sales = $sales->keyBy('order_id');
            $names = User::where('tenant_id', $actor->tenant_id)->whereIn('id', $orders->pluck('created_by')->concat($sessions->pluck('opened_by'))->unique())->pluck('name', 'id');
            $settings = SalesSetting::first();
            $tickets = $actor->can('orders.view') ? KitchenTicket::whereIn('order_id', $orders->modelKeys())->selectRaw('order_id, status, COUNT(*) as count')->groupBy('order_id', 'status')->get()->groupBy('order_id') : collect();
            $paymentIndicators = app(PaymentIndicators::class)->read($actor, $orders);
            $summaries = [];
            foreach ($sessions as $session) {
                $active = $orders->where('dining_session_id', $session->id)->where('status', '!=', 'cancelled');
                $clear = $active->every(fn ($o) => $sales->has($o->id) && bccomp(app(SaleBalance::class)->amounts($sales[$o->id])['balance_due'], '0', 4) === 0);
                $totals = [];
                $authors = [];
                $kitchen = [];
                $billing = false;
                foreach ($active as $order) {
                    $sale = $sales->get($order->id);
                    $balance = $sale ? app(SaleBalance::class)->amounts($sale) : null;
                    $billing = $billing || ($sale && bccomp($balance['balance_due'], '0', 4) > 0);
                    if (! $actor->can('orders.view')) {
                        continue;
                    }
                    $amount = $sale?->total;
                    if (! $sale && $settings?->configured) {
                        try {
                            $amount = app(SaleTotals::class)->calculate($order, $settings, '0')['total'];
                        } catch (HttpException|ValidationException) {
                            $amount = null;
                        }
                    }
                    $totals[$order->currency] ??= ['currency' => $order->currency, 'total' => '0.0000', 'due' => $actor->can('sales.view') ? '0.0000' : null, 'estimated' => false];
                    $g = &$totals[$order->currency];
                    $g['estimated'] = $g['estimated'] || ! $sale;
                    $g['total'] = $g['total'] !== null && $amount !== null ? bcadd($g['total'], $amount, 4) : null;
                    if ($actor->can('sales.view')) {
                        $due = $balance ? $balance['balance_due'] : $amount;
                        $g['due'] = $g['due'] !== null && $due !== null ? bcadd($g['due'], $due, 4) : null;
                    }
                    unset($g);
                    $authors[$order->created_by] = ['id' => $order->created_by, 'name' => $names->get($order->created_by, 'Usuario no disponible')];
                    foreach ($tickets->get($order->id, collect()) as $ticket) {
                        $kitchen[$ticket->status] = ($kitchen[$ticket->status] ?? 0) + (int) $ticket->count;
                    }
                }
                $summaries[$session->id] = ['id' => $session->id, 'revision' => $session->revision, 'guest_count' => $session->guest_count, 'waiter_name' => $session->waiter?->name, 'opened_at' => $session->opened_at, 'can_release' => $clear, 'paid_occupied' => $clear && $active->isNotEmpty(), 'release_block_reason' => $clear ? null : 'Hay pedidos sin cobrar o saldo pendiente.', 'billing' => (bool) $billing, 'totals' => array_values($totals), 'authors' => array_values($authors), 'opener_name' => $names->get($session->opened_by, 'Usuario no disponible'), 'kitchen' => $kitchen, 'payment_checks' => $active->map(fn ($order) => $paymentIndicators[$order->id] ?? null)->filter()->values()->all()];
            }
            $reserved = ReservationWindows::pending($tables->modelKeys())->where('starts_at', '<=', now())->where('ends_at', '>', now())->with('tables')->get()->flatMap(fn ($r) => $r->tables->pluck('dining_table_id'))->unique();

            return ['as_of' => now()->toIso8601String(), 'data' => $tables->map(function ($table) use ($members, $past, $summaries, $reserved, $room, $orders, $sales) {
                $id = $members->get($table->id)?->dining_session_id;
                $session = $id ? $summaries[$id] : null;
                $state = $session ? ($session['paid_occupied'] ? 'paid' : ($session['billing'] ? 'billing' : 'occupied')) : ((! $table->is_active || ! $room->is_active) ? 'blocked' : ($reserved->contains($table->id) ? 'reserved' : 'available'));
                $previous = ! $session ? $past->get($table->id)?->dining_session_id : null;

                $lastOrder = $previous ? $orders->where('dining_session_id', $previous)->where('status', '!=', 'cancelled')->last() : null;
                $lastSale = $lastOrder ? $sales->get($lastOrder->id) : null;

                return ['table' => $table->only(['id', 'name', 'shape', 'color', 'capacity', 'revision', 'x', 'y', 'width', 'height', 'rotation', 'is_active']), 'state' => $state, 'session' => $session, 'history' => $lastSale ? ['totals' => [['currency' => $lastSale->currency, 'total' => $lastSale->total, 'due' => null, 'estimated' => false]], 'label' => 'Ultimo pedido finalizado (historico)'] : null];
            })];
        });
    }
}
