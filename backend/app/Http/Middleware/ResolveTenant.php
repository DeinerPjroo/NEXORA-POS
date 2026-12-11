<?php

namespace App\Http\Middleware;

use App\Domains\Cloud\CompanyAccess;
use App\Domains\Tenancy\BranchAccess;
use App\Domains\Tenancy\TenantContext;
use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ResolveTenant
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        abort_unless($user && $user->is_active && $user->tenant->status === 'active', 403, 'Tu cuenta no está activa.');

        $continue = fn () => app(TenantContext::class)->run($user->tenant_id, fn () => app(BranchAccess::class)->run($user, fn () => $next($request)));
        if ($request->isMethodSafe()) {
            return $continue();
        }

        return DB::transaction(function () use ($user, $request, $continue) {
            Tenant::whereKey($user->tenant_id)->lockForUpdate()->firstOrFail();
            // Personal security and realtime authorization remain available; existing guards still apply.
            if (! $request->is('api/v1/auth/*', 'api/v1/broadcasting/auth')) {
                CompanyAccess::assertWritable($user->tenant_id);
            }

            return $continue();
        });
    }
}
