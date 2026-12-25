<?php

namespace App\Domains\Cloud;

final class CloudAccess
{
    public const ROLES = ['owner', 'operator', 'auditor'];

    public static function permissions(string $role): array
    {
        $own = ['cloud.dashboard.view', 'cloud.sessions.view', 'cloud.sessions.revoke'];
        if (in_array($role, ['owner', 'auditor'], true)) {
            $own[] = 'cloud.offline.view';
        }
        if ($role === 'owner') {
            $own = [...$own, 'cloud.offline.manage', 'cloud.offline.keys.manage', 'cloud.offline.release'];
        }
        if (in_array($role, ['owner', 'operator'], true)) {
            $own = [...$own, 'cloud.support.view', 'cloud.support.manage'];
        }

        return match ($role) {
            'owner' => [...$own, 'cloud.website.view', 'cloud.website.edit', 'cloud.website.publish', 'cloud.leads.view', 'cloud.leads.manage', 'cloud.billing.view', 'cloud.billing.issue', 'cloud.billing.payments', 'cloud.billing.adjust', 'cloud.billing.export', 'cloud.audit.view', 'cloud.companies.view', 'cloud.companies.manage', 'cloud.companies.access', 'cloud.branches.manage', 'cloud.companies.activity', 'cloud.plans.view', 'cloud.plans.manage', 'cloud.plans.publish', 'cloud.subscriptions.view', 'cloud.subscriptions.manage'],
            'auditor' => [...$own, 'cloud.audit.view'],
            'operator' => $own,
            default => [],
        };
    }
}
