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
            if (($data['channel'] ?? null) === 'dine_in' && ! empty($data['dining_session_id']) && DiningSession::whereKey($data['dining_session_id'])->where('branch_id', $data['branch_id'])->where('status', 'open')->exists()) {
                return []; // A service already opened at a table may be completed.
            }

            return match ($data['channel'] ?? null) {
                'takeaway' => ['pos', 'pickup'],
                'delivery' => ['pos', 'deliveries'],
                'dine_in' => ['pos'],
                default => [], // Existing request/domain validation rejects unknown channels.
            };
        }
        if ($action === 'cash.register.create' || str_starts_with($action, 'cash.open.')) {
            return ['cash'];
        }
        if ($action === 'dining.room.create' || str_starts_with($action, 'dining.table.create.')) {
            return ['dining'];
        }

        return $action === 'dining.reservation.create' ? ['reservations'] : [];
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
