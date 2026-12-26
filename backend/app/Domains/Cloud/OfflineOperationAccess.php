<?php

namespace App\Domains\Cloud;

use App\Domains\Identity\OfflineCanonicalJson;
use App\Domains\Sales\PrepareSaleQuote;
use App\Models\CourierCashAccount;
use App\Models\CourierCashTransfer;
use App\Models\IdempotencyRecord;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SalesSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class OfflineOperationAccess
{
    public static function security(User $actor, bool $write): array
    {
        $s = OfflineOperationalContext::snapshot($actor->tenant_id);
        abort_unless(isset($s['claims']) && ! in_array($s['status'], ['revoked', 'quarantined', 'restricted', 'pending_or_interrupted', 'web_only', 'permanent_not_enabled'], true), 423, 'Offline identity, security or deployment restriction.');
        if ($write) {
            abort_unless(OfflineOperationalContext::financialAuthority(), 403, 'Financial/operational offline writes have no production authority.');
        }
        abort_unless($s['claims']['installation_uuid'] === config('local_server.installation') && $actor->canAccessBranch(config('local_server.branch')), 403);

        return $s;
    }

    public static function module(string $action, array $data): array
    {
        if ($action === 'order.create') {
            return match ($data['channel'] ?? null) {
                'takeaway' => ['pos', 'pickup'],'delivery' => ['pos', 'deliveries'],default => ['pos', 'dining']
            };
        }
        $normal = CloudOperationAccess::modulesFor($action, $data);
        if ($normal) {
            return $normal;
        }
        foreach (['order.' => 'pos', 'sale.' => 'cash', 'payment.' => 'cash', 'payment-' => 'cash', 'cash.' => 'cash', 'tax_' => 'cash', 'dining.reservation.' => 'reservations', 'dining.' => 'dining', 'kitchen.' => 'kitchen', 'delivery.' => 'deliveries', 'courier.' => 'deliveries', 'inventory.cost.' => 'costs', 'inventory.' => 'inventory', 'recipe.' => 'recipes', 'purchase.' => 'purchasing', 'supplier.save.' => 'purchasing', 'supplier.' => 'payables', 'customer.' => 'customers', 'employee.' => 'employees', 'terminal.' => 'pos', 'branch.' => 'multi_branch', 'studio.' => 'studio', 'catalog.' => 'pos', 'coupon.' => 'coupons', 'membership.' => 'memberships'] as $prefix => $module) {
            if (str_starts_with($action, $prefix)) {
                return [$module];
            }
        }
        abort(403, 'Unclassified offline command; no implicit authorization.');
    }

    private static function seal(array $data): array
    {
        return [...$data, 'seal' => hash_hmac('sha256', OfflineCanonicalJson::encode($data), config('app.key'))];
    }

    public static function valid(array $data): bool
    {
        $seal = $data['seal'] ?? null;
        unset($data['seal']);

        return is_string($seal) && hash_equals($seal, hash_hmac('sha256', OfflineCanonicalJson::encode($data), config('app.key'))) && ($data['installation_uuid'] ?? null) === config('local_server.installation') && ($data['branch_id'] ?? null) === config('local_server.branch') && ($data['tenant_id'] ?? null) === config('local_server.tenant');
    }

    public static function serviceContext(array $context, array $snapshot): array
    {
        $c = $snapshot['claims'];

        return [...$context, 'offline_admission' => self::seal(['installation_uuid' => $c['installation_uuid'], 'license_uuid' => $c['license_uuid'], 'tenant_id' => config('local_server.tenant'), 'branch_id' => config('local_server.branch'), 'revision' => $c['revision'], 'captured_at' => now()->timestamp, 'modules' => $context['allowed_modules']])];
    }

    public static function usage(int $tenant): array
    {
        $base = CloudCapacity::usage($tenant);
        $payment = CloudPaymentCapabilities::usage($tenant);
        $base['device'] = DB::table('local_network_links')->where('tenant_id', $tenant)->where('branch_id', config('local_server.branch'))->where('state', '!=', 'revoked')->count();

        return [...$base, ...array_intersect_key($payment, array_flip(array_keys(CloudPaymentCapabilities::LIMITS)))];
    }

    public static function budgets(array $before, array $after, array $snapshot): void
    {
        foreach ($snapshot['claims']['budgets'] as $kind => $limit) {
            if (($after[$kind] ?? 0) > ($before[$kind] ?? 0)) {
                abort_unless($after[$kind] <= $limit, 409, 'Local assigned budget exhausted:'.$kind);
            }
        }
    }

    public static function deviceCapacity(User $actor): void
    {
        if (! OfflineOperationalContext::requested()) {
            return;
        }
        $s = self::security($actor, false);
        abort_unless($s['status'] === 'active', 409, 'No new devices after restriction.');
        abort_unless(self::usage($actor->tenant_id)['device'] < $s['claims']['budgets']['device'], 409, 'Assigned local device budget exhausted.');
    }

    public static function decide(User $actor, string $action, array $data): array
    {
        $s = self::security($actor, true);
        $modules = self::module($action, $data);
        if ($s['status'] === 'active') {
            $license = CloudLicense::forCompany($actor->tenant_id);
            foreach ($modules as $module) {
                CloudEntitlements::assertInLicense($license, $module);
            }

            return ['snapshot' => $s, 'modules' => $modules, 'continuation' => false, 'admitted_at' => now()->timestamp];
        }
        [$resource,$module] = self::reference($action, $data);
        abort_unless($resource, 409, 'No authorized expansion after commercial restriction.');
        $proof = self::obligation($actor, $resource, $module);
        abort_unless($proof, 409, 'No original offline obligation receipt for this resource.');
        if (str_starts_with($action, 'sale.collect.')) {
            abort_unless(isset($proof['maximum_amount']) && isset($data['expected_total']) && bccomp($data['expected_total'], $proof['maximum_amount'], 4) <= 0, 409, 'Collection cannot expand the original financial commitment.');
        }
        if (str_starts_with($action, 'purchase.payable.register.')) {
            abort_unless(isset($proof['maximum_amount']) && bccomp($data['amount'], $proof['maximum_amount'], 4) <= 0, 409, 'New supplier debt cannot exceed original committed purchase.');
        }

        return ['snapshot' => $s, 'modules' => $modules, 'continuation' => true, 'proof' => $proof, 'admitted_at' => now()->timestamp];
    }

    public static function admission(User $actor, string $action, Model $resource, array $decision): array
    {
        $c = $decision['snapshot']['claims'];
        $old = $decision['proof'] ?? null;
        $maximum = $old['maximum_amount'] ?? null;
        if (! $decision['continuation']) {
            if ($resource instanceof Sale) {
                $maximum = $resource->total;
            } elseif ($resource instanceof PurchaseOrder) {
                $maximum = $resource->base_total;
            } elseif ($resource instanceof Order && $resource->status !== 'cancelled') {
                $sale = $resource->sale()->first();
                $settings = SalesSetting::first();
                if ($sale) {
                    $maximum = $sale->total;
                } elseif ($settings?->configured) {
                    $maximum = app(PrepareSaleQuote::class)->calculate($resource, $settings, ['discount_amount' => '0', 'tip_amount' => '0'])['totals']['total'];
                }
            }
        }

        return self::seal(['installation_uuid' => $c['installation_uuid'], 'license_uuid' => $c['license_uuid'], 'tenant_id' => $actor->tenant_id, 'branch_id' => config('local_server.branch'), 'resource_type' => $resource::class, 'resource_id' => $resource->id, 'action' => $action, 'revision' => $c['revision'], 'captured_at' => $decision['admitted_at'], 'modules' => $old['modules'] ?? $c['modules'], 'maximum_amount' => $maximum, 'continuation_only' => $decision['continuation'], 'origin' => $old ? ['type' => $old['resource_type'], 'id' => $old['resource_id']] : null]);
    }

    private static function reference(string $action, array $data): array
    {
        if (preg_match('/\Acourier\.cash\.([0-9]+)\z/', $action, $m) && ($data['kind'] ?? null) === 'return') {
            return [self::funds((int) $m[1]), 'deliveries'];
        }
        if (str_starts_with($action, 'cash.open.') && ($data['completion_custody_kind'] ?? null) === 'courier_return') {
            return [self::funds((int) $data['completion_custody_id']), 'deliveries'];
        }
        if (preg_match('/\Acash\.open\./', $action)) {
            foreach (['completion_order_id' => ['Order', 'cash'], 'completion_payable_id' => ['SupplierPayable', 'payables'], 'completion_custody_id' => ['CourierCollection', 'deliveries'], 'completion_payment_id' => ['SupplierPayment', 'payables']] as $field => $ref) {
                if (isset($data[$field])) {
                    return [self::find($ref[0], (int) $data[$field]), $ref[1]];
                }
            }
        }
        $map = ['sale.collect.' => ['Order', 'cash'], 'sale.payments.' => ['Sale', 'cash'], 'sale.refund.' => ['Sale', 'cash'], 'sale.refunds.' => ['Sale', 'cash'], 'cash.close.' => ['CashSession', 'cash'], 'dining.session.close.' => ['DiningSession', 'dining'], 'kitchen.dispatch.' => ['Order', 'kitchen'], 'kitchen.ticket.state.' => ['KitchenTicket', 'kitchen'], 'order.state.' => ['Order', 'pos'], 'delivery.state.' => ['OrderDelivery', 'deliveries'], 'courier.settlement.' => ['CourierCollection', 'deliveries'], 'purchase.order.receive.' => ['PurchaseOrder', 'purchasing'], 'purchase.order.cancel.' => ['PurchaseOrder', 'purchasing'], 'purchase.payable.register.' => ['PurchaseOrder', 'payables'], 'supplier.payment.' => ['SupplierPayable', 'payables'], 'supplier.credit.' => ['SupplierPayable', 'payables'], 'supplier.recover.' => ['SupplierPayment', 'payables'], 'inventory.consumption.resolve.' => ['InventoryConsumptionEntry', 'inventory'], 'payment.verification.create.' => ['Order', 'cash'], 'payment.verification.resolve.' => ['PaymentVerificationRequest', 'cash'], 'payment.review.' => ['Payment', 'cash']];
        foreach ($map as $prefix => $ref) {
            if (str_starts_with($action, $prefix) && ctype_digit(substr($action, strlen($prefix)))) {
                return [self::find($ref[0], (int) substr($action, strlen($prefix))), $ref[1]];
            }
        }

        return [null, null];
    }

    private static function find(string $model, int $id): Model
    {
        $class = 'App\\Models\\'.$model;
        $r = $class::whereKey($id)->firstOrFail();
        abort_unless($r->tenant_id === config('local_server.tenant') && (! $r->getAttribute('branch_id') || $r->branch_id === config('local_server.branch')), 403);

        return $r;
    }

    private static function funds(int $courier): Model
    {
        $a = CourierCashAccount::where('courier_id', $courier)->where('branch_id', config('local_server.branch'))->firstOrFail();

        return CourierCashTransfer::where('courier_cash_account_id', $a->id)->where('kind', 'advance')->firstOrFail();
    }

    public static function summary(User $actor, array $state): array
    {
        $used = self::usage($actor->tenant_id);
        $budgets = [];
        foreach ($state['claims']['budgets'] ?? [] as $kind => $limit) {
            $budgets[$kind] = ['assigned' => $limit, 'consumed' => $used[$kind] ?? 0, 'remaining' => max(0, $limit - ($used[$kind] ?? 0))];
        }
        $new = ($state['status'] ?? null) === 'active';

        return [...$state, 'budgets' => $budgets, 'effective_modules' => $state['claims']['modules'] ?? [], 'payment_capabilities' => $state['claims']['payment_capabilities'] ?? [], 'new_operations_allowed' => $new, 'financial_operations_enabled' => in_array($state['status'] ?? null, ['active', 'expired', 'offline_expired', 'scheduled'], true) && OfflineOperationalContext::financialAuthority(), 'continuation_requires' => 'original scoped and sealed operation receipt; original domain permissions/amounts/revisions', 'continuation_states' => ['expired', 'offline_expired', 'scheduled'], 'restrictions' => $new ? [] : [$state['status'] ?? 'unknown']];
    }

    private static function obligation(User $actor, Model $resource, string $module, int $depth = 0): ?array
    {
        abort_if($depth > 4, 409, 'Original obligation chain too deep.');
        $receipts = IdempotencyRecord::where('resource_type', $resource::class)->where('resource_id', $resource->id)->whereNotNull('offline_commercial_context')->orderByDesc('id')->limit(100)->get();
        foreach ($receipts as $receipt) {
            $p = $receipt->offline_commercial_context;
            if ($p && self::valid($p) && $p['resource_type'] === $resource::class && $p['resource_id'] === $resource->id && in_array($module, $p['modules'], true)) {
                return $p;
            }
        }
        foreach (['order_id' => 'Order', 'sale_id' => 'Sale', 'purchase_order_id' => 'PurchaseOrder', 'supplier_payable_id' => 'SupplierPayable', 'inventory_consumption_id' => 'InventoryConsumption'] as $key => $class) {
            if ($resource->getAttribute($key)) {
                $p = self::obligation($actor, self::find($class, (int) $resource->getAttribute($key)), $module, $depth + 1);
                if ($p) {
                    return $p;
                }
            }
        }

        return null;
    }
}
