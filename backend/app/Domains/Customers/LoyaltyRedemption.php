<?php

namespace App\Domains\Customers;

use App\Domains\Identity\Audit;
use App\Domains\Operations\Money;
use App\Domains\Sales\SaleBalance;
use App\Models\Customer;
use App\Models\LoyaltyEntry;
use App\Models\LoyaltyPolicy;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\Sale;
use App\Models\SaleLoyaltySnapshot;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class LoyaltyRedemption
{
    public static function requested(array $data): bool
    {
        return isset($data['loyalty_points']) && is_string($data['loyalty_points']) && preg_match('/^[1-9][0-9]{0,29}$/D', $data['loyalty_points']);
    }

    public static function authorize(): void
    {
        foreach (['orders.view', 'customers.view', 'loyalty.redeem', 'sales.collect', 'sales.discount'] as $permission) {
            Gate::authorize($permission);
        }
    }

    public function context(Order $order, ?CarbonInterface $at = null): array
    {
        self::authorize();
        if ($order->status === 'cancelled' || $order->sale()->exists()) {
            return ['available' => false, 'reason' => 'El canje solo está disponible antes del primer cobro.'];
        }
        $id = $order->channel === 'delivery' ? OrderDelivery::where('order_id', $order->id)->value('customer_id') : $order->customer_id;
        $customer = $id ? Customer::where('branch_id', $order->branch_id)->find($id) : null;
        if (! $customer || ! $customer->is_active) {
            return ['available' => false, 'reason' => 'Selecciona un cliente activo de la libreta para canjear puntos.'];
        }
        $policy = LoyaltyPolicy::where('branch_id', $order->branch_id)->where('effective_at', '<=', $at ?? now())->orderByDesc('revision')->first();
        if (! $policy || $policy->schema_version !== 2 || ! $policy->redemption_enabled) {
            return ['available' => false, 'reason' => 'No hay condiciones de canje vigentes en esta sucursal.'];
        }
        abort_unless($policy->currency === $order->currency && $policy->redemption_mode === 'fixed_discount', 409, 'La moneda o las condiciones de canje no son compatibles.');

        return ['available' => true, 'customer_id' => $customer->id, 'customer_name' => $customer->name, 'balance' => app(LoyaltyBalance::class)->amount($customer->id, $order->branch_id), 'policy_id' => $policy->id, 'policy_revision' => $policy->revision, 'points_per_block' => $policy->redemption_points, 'discount_per_block' => $policy->redemption_amount, 'currency' => $policy->currency];
    }

    public function quote(Order $order, array $data, ?CarbonInterface $at = null): ?array
    {
        if (! self::requested($data)) {
            return null;
        }
        $c = $this->context($order, $at);
        abort_unless($c['available'], 409, $c['reason'] ?? 'El canje no está disponible.');
        abort_unless(isset($data['loyalty_policy_revision'], $data['expected_loyalty_balance']) && is_string($data['expected_loyalty_balance']) && preg_match('/^-?(?:0|[1-9][0-9]{0,37})$/D', $data['expected_loyalty_balance']), 422, 'Confirma la versión y el saldo de puntos.');
        abort_unless($c['policy_revision'] === (int) $data['loyalty_policy_revision'] && bccomp($c['balance'], $data['expected_loyalty_balance'], 0) === 0, 409, 'El saldo o la regla de puntos cambió. Actualiza antes de cobrar.');
        abort_unless(($data['discount_type'] ?? 'fixed') === 'fixed' && bccomp($data['discount_amount'] ?? '0', '0', 4) === 0, 422, 'El canje no se combina con otro descuento.');
        abort_unless(bccomp($data['loyalty_points'], $c['balance'], 0) <= 0, 422, 'No hay suficientes puntos para este canje.');
        abort_unless(bcmod($data['loyalty_points'], $c['points_per_block'], 0) === '0', 422, 'Selecciona bloques completos de puntos.');
        $discount = Money::bounded(bcmul(bcdiv($data['loyalty_points'], $c['points_per_block'], 0), $c['discount_per_block'], 4));

        return ['schema_version' => 1, 'customer_id' => $c['customer_id'], 'customer_name' => $c['customer_name'], 'policy_id' => $c['policy_id'], 'policy_revision' => $c['policy_revision'], 'points' => $data['loyalty_points'], 'discount_amount' => $discount, 'points_per_block' => $c['points_per_block'], 'discount_per_block' => $c['discount_per_block'], 'currency' => $c['currency'], 'return_rule' => 'full_refund_only'];
    }

    public function adjustments(array $data, ?array $redemption): array
    {
        return $redemption ? [...$data, 'discount_type' => 'fixed', 'discount_amount' => $redemption['discount_amount'], 'discount_reason' => 'Canje de '.$redemption['points'].' puntos'] : $data;
    }

    public function spend(User $actor, Sale $sale, SaleLoyaltySnapshot $snapshot, array $redemption): void
    {
        abort_unless(DB::transactionLevel() > 0 && $snapshot->customer_id === $redemption['customer_id'] && $snapshot->loyalty_policy_id === $redemption['policy_id'], 500, 'El snapshot de canje no coincide.');
        $entry = LoyaltyEntry::create(['branch_id' => $sale->branch_id, 'sale_id' => $sale->id, 'customer_id' => $snapshot->customer_id, 'sale_loyalty_snapshot_id' => $snapshot->id, 'actor_id' => $actor->id, 'kind' => 'redeem', 'points' => $redemption['points'], 'created_at' => now()]);
        Audit::record('customer.loyalty.redeem', 'Se aplicó un canje dentro de la venta y su cobro.', $actor, ['sale_id' => $sale->id, 'loyalty_entry_id' => $entry->id, 'policy_revision' => $redemption['policy_revision']]);
    }

    public function restore(User $actor, Sale $sale): void
    {
        if (! $sale->loyalty_redemption) {
            return;
        }
        abort_unless(DB::transactionLevel() > 0, 500);
        $sale->load('payments', 'refunds');
        $balance = app(SaleBalance::class)->amounts($sale);
        if (bccomp($balance['refunded_amount'], '0', 4) <= 0 || ($sale->status !== 'refunded' && (bccomp($balance['net_paid_amount'], '0', 4) !== 0 || bccomp($balance['balance_due'], '0', 4) !== 0))) {
            return;
        }
        $entry = LoyaltyEntry::where('sale_id', $sale->id)->where('kind', 'redeem')->firstOrFail();
        if (LoyaltyEntry::where('sale_loyalty_snapshot_id', $entry->sale_loyalty_snapshot_id)->where('kind', 'redeem_return')->exists()) {
            return;
        }
        $returned = LoyaltyEntry::create(['branch_id' => $entry->branch_id, 'sale_id' => $sale->id, 'customer_id' => $entry->customer_id, 'sale_loyalty_snapshot_id' => $entry->sale_loyalty_snapshot_id, 'actor_id' => $actor->id, 'kind' => 'redeem_return', 'points' => $entry->points, 'original_entry_id' => $entry->id, 'created_at' => now()]);
        Audit::record('customer.loyalty.redeem_return', 'Se reintegraron puntos canjeados al cerrar la devolución completa, sin equivalencia en efectivo.', $actor, ['sale_id' => $sale->id, 'loyalty_entry_id' => $returned->id, 'original_entry_id' => $entry->id]);
    }
}
