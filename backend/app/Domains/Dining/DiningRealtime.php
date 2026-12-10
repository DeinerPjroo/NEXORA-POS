<?php

namespace App\Domains\Dining;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class DiningRealtime
{
    public static function authorize(User $user, string $tenant, string $branch): bool
    {
        return (string) $user->tenant_id === $tenant && $user->hasPermission('dining.view') && Branch::whereKey($branch)->where('is_active', true)->exists();
    }

    public static function changed(Model $model): void
    {
        if (config('broadcasting.default') !== 'reverb' || ! $model->branch_id) {
            return;
        }
        $tenant = (int) $model->tenant_id;
        $branch = (int) $model->branch_id;
        DB::afterCommit(function () use ($tenant, $branch) {
            try {
                event(new DiningChanged($tenant, $branch));
            } catch (\Throwable) {
                Log::warning('Dining realtime unavailable; periodic API refresh remains active.');
            }
        });
    }
}
