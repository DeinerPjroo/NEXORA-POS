<?php

namespace App\Domains\Identity;

use App\Domains\Development\HistoricalSimulation;
use App\Models\AuditLog;
use App\Models\User;

final class Audit
{
    public static function record(string $action, string $description, ?User $actor = null, array $metadata = []): void
    {
        $simulation = HistoricalSimulation::metadata();
        if ($simulation !== null) {
            $metadata['simulation'] = $simulation;
        }
        AuditLog::create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'description' => $description,
            'metadata' => $metadata,
            'ip_address' => request()->ip(),
            'created_at' => $simulation !== null ? HistoricalSimulation::realNow()->setTimezone(config('app.timezone')) : now(),
        ]);
    }
}
