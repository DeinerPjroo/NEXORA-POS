<?php

namespace App\Domains\Identity;

final class LocalCommercialView
{
    // Explicit read DTO: never spread runtime state or supervisor configuration.
    public static function project(array $state, string $company, int $branch, string $installation, ?string $branchName = null): array
    {
        $claims = $state['claims'] ?? [];

        return [
            'company' => $company, 'branch_id' => $branch, 'branch_name' => $branchName, 'installation_uuid' => $installation,
            'plan' => $claims['plan']['name'] ?? null, 'modality' => $claims['deployment'] ?? null,
            'status' => $state['status'], 'expires_at' => $claims['expires_at'] ?? null,
            'last_validation' => $state['last_validation'] ?? null,
            'offline_remaining_seconds' => $state['offline_remaining_seconds'] ?? 0,
            'revision' => $claims['revision'] ?? null, 'trust_state' => $state['trust_state'] ?? 'unavailable',
            'commercial_revision' => $claims['commercial_revision'] ?? null,
            'quarantined' => $state['quarantined'] ?? false, 'restriction' => $state['restriction'] ?? null,
            'modules' => $state['effective_modules'] ?? [], 'budgets' => $state['budgets'] ?? [],
            'continuation_requires' => $state['continuation_requires'] ?? null,
            'continuation_states' => $state['continuation_states'] ?? [],
            'financial_operations_enabled' => false,
        ];
    }
}
