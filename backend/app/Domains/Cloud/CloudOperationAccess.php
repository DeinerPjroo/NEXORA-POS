<?php

namespace App\Domains\Cloud;

use App\Models\DiningSession;

final class CloudOperationAccess
{
    // Invoked only for fresh commands under the shared Tenant lock, after receipt lookup.
    // Completion, payments, refunds, kitchen and existing-order changes are not new starts.
    public static function modulesFor(string $action, array $data): array
    {
        if ($action === 'order.create') {
            if (! empty($data['append_order_id'])) {
                return []; // CreateOrder always resolves/validates this existing root; it cannot create a new one.
            }
            $session = ($data['channel'] ?? null) === 'dine_in' && ! empty($data['dining_session_id']) ? DiningSession::whereKey($data['dining_session_id'])->where('branch_id', $data['branch_id'])->where('status', 'open')->first() : null;
            if ($session && CommercialServiceContext::permits($session->commercial_context, 'pos')) {
                return []; // A service already opened at a table may be completed.
            }

            return match ($data['channel'] ?? null) {
                'takeaway' => ['pos', 'pickup'],
                'delivery' => ['pos', 'deliveries'],
                'dine_in' => ['pos'],
                default => [], // Existing request/domain validation rejects unknown channels.
            };
        }
        if (str_starts_with($action, 'courier.cash.') && ($data['kind'] ?? null) === 'advance') {
            return ['cash', 'deliveries'];
        }
        if (str_starts_with($action, 'cash.open.') && (isset($data['completion_order_id']) || isset($data['completion_payable_id']) || isset($data['completion_custody_id']) || isset($data['completion_payment_id']))) {
            return []; // CashCompletion validates the existing obligation before any session is created.
        }
        if ($action === 'cash.register.create' || str_starts_with($action, 'cash.open.')) {
            return ['cash'];
        }
        if ($action === 'dining.room.create' || str_starts_with($action, 'dining.table.create.')) {
            return ['dining'];
        }

        foreach (['coupon.save.' => 'coupons', 'membership.program.' => 'memberships', 'recipe.save.' => 'recipes'] as $prefix => $module) {
            if (str_starts_with($action, $prefix) && ! str_ends_with($action, '.new') && filter_var($data['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
                return [$module];
            }
        }
        $starts = [
            'dining.reservation.create' => 'reservations',
            'inventory.item.create' => 'inventory',
            'purchase.order.create' => 'purchasing',
            'supplier.save.new' => 'purchasing',
            'recipe.save.new' => 'recipes',
            'customer.save.new' => 'customers',
            'membership.program.new' => 'memberships',
            'coupon.save.new' => 'coupons',
            'employee.shift.create' => 'attendance',
            'kitchen.station.create' => 'kitchen',
            'employee.save.new' => 'employees',
            'terminal.save.new' => 'pos',
        ];
        if (isset($starts[$action])) {
            return [$starts[$action]];
        }
        if (str_starts_with($action, 'customer.membership.') && ($data['action'] ?? null) === 'enroll') {
            return ['memberships'];
        }
        if ($action === 'employee.commission.policy' && filter_var($data['is_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return ['commissions'];
        }
        if ($action === 'customer.loyalty.policy' && (filter_var($data['is_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN) || filter_var($data['redemption_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN))) {
            return ['loyalty'];
        }
        if (str_starts_with($action, 'inventory.cost.')) {
            return ['costs'];
        }

        return [];
    }

    public static function assertStart(int $tenantId, string $action, array $data): void
    {
        $modules = self::modulesFor($action, $data);
        if (! $modules) {
            return;
        }
        $license = CloudLicense::forCompany($tenantId);
        foreach ($modules as $module) {
            CloudEntitlements::assertInLicense($license, $module);
        }
    }
}
