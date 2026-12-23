<?php

namespace App\Domains\Tenancy;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class BranchAccess
{
    private ?array $ids = null;

    private const DIRECT = ['payment_verification_requests', 'payment_capture_devices', 'payment_capture_pairings', 'payment_capture_tokens', 'payment_captures', 'payment_evidence', 'pos_terminal_bindings', 'pos_terminals', 'coupon_uses', 'coupons', 'membership_programs', 'customer_memberships', 'sale_loyalty_snapshots', 'loyalty_entries', 'loyalty_policies', 'sale_commission_snapshots', 'commission_policies', 'employee_attendances', 'employee_attendance_exits', 'employee_attendance_opens', 'employee_shifts', 'employee_shift_cancellations', 'supplier_recoveries', 'supplier_credits', 'supplier_payments', 'supplier_payables', 'purchase_receipts', 'purchase_receipt_lines', 'purchase_order_events', 'purchase_orders', 'purchase_order_lines', 'inventory_consumption_resolutions', 'inventory_consumptions', 'inventory_consumption_entries', 'inventory_consumption_aliases', 'inventory_consumption_policies', 'inventory_item_costs', 'inventory_lot_balances', 'inventory_lot_events', 'inventory_lot_receipts', 'inventory_counts', 'inventory_balances', 'inventory_movements', 'courier_collections', 'courier_settlements', 'courier_cash_accounts', 'courier_cash_transfers', 'courier_availabilities', 'delivery_policies', 'delivery_zones', 'customers', 'customer_addresses', 'order_deliveries', 'cash_registers', 'cash_sessions', 'orders', 'sales', 'payments', 'sale_refunds', 'payment_reviews', 'dining_rooms', 'dining_tables', 'dining_sessions', 'dining_session_tables', 'dining_reservations', 'dining_reservation_tables', 'kitchen_stations', 'kitchen_routes', 'kitchen_dispatches', 'kitchen_tickets'];

    private const PARENTS = ['payment_verification_events' => ['request_id', 'payment_verification_requests'], 'payment_evidence_links' => ['payment_id', 'payments'], 'order_item_changes' => ['order_id', 'orders'], 'delivery_events' => ['order_id', 'orders'], 'preparation_corrections' => ['order_id', 'orders'], 'cash_movements' => ['cash_session_id', 'cash_sessions'], 'order_items' => ['order_id', 'orders'], 'order_events' => ['order_id', 'orders'], 'order_combos' => ['order_id', 'orders'], 'sale_accounts' => ['sale_id', 'sales'], 'dining_events' => ['dining_session_id', 'dining_sessions'], 'kitchen_ticket_lines' => ['order_id', 'orders'], 'kitchen_ticket_events' => ['order_id', 'orders']];

    public function run(User $user, callable $callback): mixed
    {
        $previous = $this->ids;
        $this->ids = $user->all_branches ? null : DB::table('employee_branches')->where('tenant_id', $user->tenant_id)->where('user_id', $user->id)->pluck('branch_id')->map(fn ($id) => (int) $id)->all();
        try {
            if (config('local_server.network')) {
                $branch = config('local_server.branch');
                abort_unless((int) $user->tenant_id === config('local_server.tenant') && $user->canAccessBranch($branch), 403, 'Usuario fuera de esta instalacion.');
                $this->ids = $this->ids === null ? [$branch] : array_values(array_intersect($this->ids, [$branch]));
            }

            return $callback();
        } finally {
            $this->ids = $previous;
        }
    }

    public function apply(Builder $query): void
    {
        if ($this->ids === null) {
            return;
        }
        $model = $query->getModel();
        $table = $model->getTable();
        if ($table === 'inventory_transfers') {
            $query->whereIn('from_branch_id', $this->ids)->whereIn('to_branch_id', $this->ids);

            return;
        }
        if ($table === 'branches' || in_array($table, self::DIRECT, true)) {
            $query->whereIn($model->qualifyColumn($table === 'branches' ? 'id' : 'branch_id'), $this->ids);
        } elseif (isset(self::PARENTS[$table])) {
            [$key, $parent] = self::PARENTS[$table];
            $query->whereIn($model->qualifyColumn($key), DB::table($parent)->where('tenant_id', app(TenantContext::class)->id())->whereIn('branch_id', $this->ids)->select('id'));
        }
    }

    public function assertWrite(Model $model): void
    {
        if ($this->ids === null) {
            return;
        }
        $table = $model->getTable();
        if ($table === 'inventory_transfers') {
            abort_unless(in_array((int) $model->from_branch_id, $this->ids, true) && in_array((int) $model->to_branch_id, $this->ids, true), 403, 'Sucursales no autorizadas.');

            return;
        }
        if ($table === 'branches' || in_array($table, self::DIRECT, true)) {
            abort_unless(in_array((int) ($table === 'branches' ? $model->id : $model->branch_id), $this->ids, true), 403, 'Sucursal no autorizada.');
        } elseif (isset(self::PARENTS[$table])) {
            [$key, $parent] = self::PARENTS[$table];
            abort_unless(DB::table($parent)->where('tenant_id', app(TenantContext::class)->id())->whereIn('branch_id', $this->ids)->where('id', $model->$key)->exists(), 403, 'Sucursal no autorizada.');
        }
    }
}
