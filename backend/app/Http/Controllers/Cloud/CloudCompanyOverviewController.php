<?php

namespace App\Http\Controllers\Cloud;

use App\Http\Controllers\Controller;
use App\Models\CloudAuditLog;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class CloudCompanyOverviewController extends Controller
{
    public function __invoke(string $company)
    {
        return DB::transaction(function () use ($company) {
            $tenant = Tenant::findOrFail($company);
            $query = fn (string $table) => DB::table($table)->where('tenant_id', $tenant->id);
            $profile = $query('cloud_company_profiles')->first(['primary_admin_id']);
            $primary = $profile?->primary_admin_id ? $query('users')->where('id', $profile->primary_admin_id)->where('is_active', true)->whereExists(function ($q) use ($tenant) {
                $q->selectRaw('1')->from('roles')->whereColumn('roles.id', 'users.role_id')->where('roles.tenant_id', $tenant->id)->where('roles.is_owner', true);
            })->exists() : false;
            $last = $query('audit_logs')->max('created_at');
            $result = ['generated_at' => now()->toISOString(), 'registered_at' => $tenant->created_at->toISOString(),
                'configuration' => ['currency' => $tenant->currency, 'timezone' => $tenant->timezone, 'locale' => $tenant->locale, 'checkout_confirmed' => (bool) $query('sales_settings')->value('configured'), 'primary_admin_active' => $primary],
                'counts' => ['branches' => $query('branches')->count(), 'active_branches' => $query('branches')->where('is_active', true)->count(), 'accounts' => $query('users')->count(), 'active_accounts' => $query('users')->where('is_active', true)->count(), 'products' => $query('products')->count(), 'active_products' => $query('products')->where('is_active', true)->count(), 'orders' => $query('orders')->count(), 'unfinished_orders' => $query('orders')->whereNotIn('status', ['delivered', 'cancelled'])->count(), 'open_cash_sessions' => $query('cash_sessions')->whereNull('closed_at')->count()],
                'last_recorded_activity_at' => $last ? Carbon::parse($last, config('app.timezone'))->toISOString() : null];
            CloudAuditLog::create(['cloud_user_id' => Auth::guard('cloud')->id(), 'action' => 'cloud.company.overview', 'context' => ['tenant_id' => $tenant->id], 'created_at' => now()]);

            return ['data' => $result];
        });
    }
}
