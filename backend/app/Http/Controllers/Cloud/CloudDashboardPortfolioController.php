<?php

namespace App\Http\Controllers\Cloud;

use App\Http\Controllers\Controller;
use App\Models\CloudSubscriptionEvent;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CloudDashboardPortfolioController extends Controller
{
    public function __invoke(Request $request)
    {
        $f = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $start = CarbonImmutable::parse($f['from'], config('app.timezone'))->startOfDay();
        $end = CarbonImmutable::parse($f['to'], config('app.timezone'))->addDay()->startOfDay();
        abort_if($start->diffInDays($end) > 367, 422, 'Consulta hasta 366 dias.');

        return DB::transaction(function () use ($start, $end) {
            $now = CarbonImmutable::now();
            $events = CloudSubscriptionEvent::orderByDesc('revision')->orderByDesc('id')->limit(50001)->get();
            abort_if($events->count() > 50000, 422, 'El volumen contractual requiere una consulta ampliada.');
            $current = $events->filter(fn ($e) => $e->starts_at->lte($now) && $e->ends_at->gt($now))->unique('cloud_subscription_id');
            $latest = $events->unique('cloud_subscription_id');
            $plans = [];
            $modules = [];
            foreach ($current as $event) {
                $key = $event->cloud_plan_id;
                $plans[$key] ??= ['plan_id' => $key, 'companies' => 0];
                $plans[$key]['companies']++;
                if ($event->schema_version === 1 && is_array($event->conditions['modules'] ?? null)) {
                    foreach (array_unique($event->conditions['modules']) as $module) {
                        if (is_string($module)) {
                            $modules[$module] = ($modules[$module] ?? 0) + 1;
                        }
                    }
                }
            }
            ksort($plans);
            ksort($modules);
            $companyQuery = DB::table('tenants')->leftJoin('cloud_company_access as access', 'access.tenant_id', '=', 'tenants.id');
            $counts = [
                'companies' => DB::table('tenants')->count(),
                'active_companies' => (clone $companyQuery)->where('tenants.status', 'active')->where(fn ($q) => $q->whereNull('access.state')->orWhere('access.state', 'enabled'))->count(),
                'suspended_companies' => (clone $companyQuery)->where('access.state', 'suspended')->count(),
                'new_companies' => DB::table('tenants')->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
                'trial_companies' => $current->where('cycle', 'trial')->count(),
                'active_subscriptions' => $current->whereIn('cycle', ['monthly', 'annual'])->count(),
                'expired_subscriptions' => $latest->filter(fn ($e) => $e->ends_at->lte($now))->count(),
                'scheduled_subscriptions' => $latest->filter(fn ($e) => $e->starts_at->gt($now))->whereNotIn('cloud_subscription_id', $current->pluck('cloud_subscription_id'))->count(),
                'expiring_30_days' => $current->filter(fn ($e) => $e->ends_at->lte($now->addDays(30)))->count(),
                'renewals' => $events->filter(fn ($e) => $e->kind === 'renewed' && $e->created_at->gte($start) && $e->created_at->lt($end))->count(),
                'cancellations' => DB::table('cloud_subscription_transitions')->where('to_state', 'cancelled')->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
                'branches' => DB::table('branches')->count(),
                'employees' => DB::table('users')->join('roles', fn ($j) => $j->on('roles.id', '=', 'users.role_id')->on('roles.tenant_id', '=', 'users.tenant_id'))->where('roles.is_owner', false)->count(),
                'terminals' => DB::table('pos_terminals')->count(),
            ];
            $evolution = DB::table('tenants')->where('created_at', '>=', $start)->where('created_at', '<', $end)->selectRaw('DATE(created_at) as day, COUNT(*) as companies')->groupByRaw('DATE(created_at)')->orderBy('day')->get();

            return response()->json(['generated_at' => $now->toISOString(), 'timezone' => config('app.timezone'), 'counts' => $counts, 'plans' => array_values($plans), 'modules' => collect($modules)->map(fn ($count, $code) => ['code' => $code, 'companies' => $count])->values(), 'new_companies_by_day' => $evolution])->header('Cache-Control', 'no-store, private');
        });
    }
}
