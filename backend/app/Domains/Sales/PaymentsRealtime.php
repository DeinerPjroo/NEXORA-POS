<?php

namespace App\Domains\Sales;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class PaymentsRealtime
{
    private static array $pending = [];

    public static function allowed(User $user): bool
    {
        return $user->is_active && ($user->hasPermission('payments.verification.view') || $user->hasPermission('sales.collect') && ($user->hasPermission('payments.verification.request') || $user->hasPermission('payments.evidence.upload')));
    }

    public static function authorize(User $user, string $tenant, string $branch): bool
    {
        return (string) $user->tenant_id === $tenant && self::allowed($user) && $user->canAccessBranch((int) $branch) && Branch::whereKey($branch)->where('is_active', true)->exists();
    }

    public static function changed(Model $model): void
    {
        if (config('broadcasting.default') !== 'reverb' || ! $model->branch_id) {
            return;
        }
        $tenant = (int) $model->tenant_id;
        $branch = (int) $model->branch_id;
        self::defer('payments.'.$tenant.'.'.$branch, fn () => new PaymentsChanged($tenant, $branch));
    }

    public static function defer(string $channel, callable $event): void
    {
        if (config('broadcasting.default') !== 'reverb') {
            return;
        }
        $level = DB::transactionLevel();
        $key = DB::getDefaultConnection().'.'.$channel.'.'.$level;
        if ($level > 0) {
            if (isset(self::$pending[$key])) {
                return;
            }
            self::$pending[$key] = true;
            DB::afterRollBack(function () use ($key) {
                unset(self::$pending[$key]);
            });
        }
        DB::afterCommit(function () use ($event, $key) {
            unset(self::$pending[$key]);
            try {
                event($event());
            } catch (\Throwable) {
                Log::warning('Payments realtime unavailable; periodic authorized refresh remains active.');
            }
        });
    }
}
