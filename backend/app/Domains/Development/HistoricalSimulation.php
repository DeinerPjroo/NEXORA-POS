<?php

namespace App\Domains\Development;

use App\Domains\Cloud\CloudLicense;
use App\Domains\Cloud\CompanyAccess;
use App\Domains\Tenancy\BranchAccess;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Process-local capability. No configuration flag, HTTP input or persisted grant can enable it. */
final class HistoricalSimulation
{
    private static ?array $scope = null;

    private static bool $commercial = false;

    public static function realNow(): CarbonImmutable
    {
        return CarbonImmutable::instance(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }

    public static function metadata(): ?array
    {
        return self::$scope === null ? null : [...self::$scope, 'executed_at' => self::realNow()->toISOString()];
    }

    public static function commercial(int $tenant, callable $callback): mixed
    {
        if (self::$scope === null || self::$commercial) {
            return $callback();
        }
        if ($tenant !== 1) {
            throw new LogicException('Simulacion limitada a tenant1.');
        }
        self::$commercial = true;
        try {
            $real = self::realNow();

            return Carbon::withTestNow($real, fn () => CarbonImmutable::withTestNow($real, $callback));
        } finally {
            self::$commercial = false;
        }
    }

    public static function requiresCommercialClock(): bool
    {
        return self::$scope !== null && ! self::$commercial;
    }

    public static function at(CarbonImmutable $instant, callable $operation): mixed
    {
        $previous = self::$scope ?? throw new LogicException('Falta contexto historico.');
        $day = $instant->setTimezone($previous['timezone'])->toDateString();
        if ($day < $previous['from'] || $day > $previous['to']) {
            throw new LogicException('Fecha fuera del lote.');
        }
        self::$scope['historical_at'] = $instant->toISOString();
        try {
            return Carbon::withTestNow($instant, fn () => CarbonImmutable::withTestNow($instant, $operation));
        } finally {
            self::$scope = $previous;
        }
    }

    public function run(User $actor, array $plan, CarbonImmutable $historical, callable $operation): mixed
    {
        if (PHP_SAPI !== 'cli' || ! app()->runningInConsole() || isset($_SERVER['REQUEST_METHOD']) || ! app()->environment(['local', 'testing']) || app()->configurationIsCached() || self::$scope !== null) {
            throw new LogicException('Contexto historico exclusivo de consola local aislada; no HTTP/produccion/anidacion.');
        }
        $configuration = $plan['configuration'];
        if ((int) $configuration['tenant_id'] !== 1 || (int) $actor->tenant_id !== 1) {
            throw new LogicException('Solo Louis Pizza tenant1.');
        }
        // Reuses strict database/disk/company/branch checks; the old historical coverage
        // blocker is replaced ONLY inside this capability by live commercial evaluation.
        $preflight = app(RestaurantSimulationPreflight::class)->inspect([
            'tenant' => 1, 'branch' => $configuration['branch_id'], 'from' => $configuration['from'], 'to' => $configuration['to'],
            'seed' => $configuration['seed'], 'batch' => $configuration['batch'], 'daily_orders' => $configuration['daily_orders'],
        ]);
        if (! hash_equals($preflight['plan']['plan_hash'], $plan['plan_hash']) || array_filter($preflight['preflight']['blockers'], fn ($b) => $b['code'] !== 'historical_commercial_coverage')) {
            throw new LogicException('Plan alterado o preflight bloqueado.');
        }
        $day = $historical->setTimezone($configuration['timezone'])->toDateString();
        if ($day < $configuration['from'] || $day > $configuration['to']) {
            throw new LogicException('Fecha fuera del lote.');
        }

        return app(TenantContext::class)->run(1, function () use ($actor, $plan, $historical, $operation, $configuration) {
            $current = User::findOrFail($actor->id);
            if (! $current->is_active || $current->mfa_version !== $actor->mfa_version || ! $current->role()->where('is_owner', true)->exists() || ! $current->canAccessBranch((int) $configuration['branch_id'])) {
                throw new LogicException('Se requiere propietario vigente con acceso a la sucursal.');
            }
            CompanyAccess::assertWritable(1);
            $license = CloudLicense::forCompany(1);
            if ($license['mode'] !== 'subscription' || ! in_array($license['coverage_state'], ['active', 'trial'], true) || ! $license['terms'] || ! $license['source']) {
                throw new LogicException('Se requiere contrato DEMO actualmente vigente.');
            }
            $source = DB::table('cloud_subscription_events')->where('id', $license['source']['period_id'])->where('tenant_id', 1)->first();
            if (! $source || bccomp($source->amount, '0', 4) !== 0) {
                throw new LogicException('Simulacion solo bajo contrato de desarrollo sin cobros.');
            }
            $previous = Auth::user();
            $broadcast = config('broadcasting.default');
            Auth::setUser($current);
            config(['broadcasting.default' => 'null']);
            self::$scope = ['schema_version' => 1, 'label' => 'SIMULADO', 'batch' => $configuration['batch'], 'plan_hash' => $plan['plan_hash'], 'tenant_id' => 1,
                'from' => $configuration['from'], 'to' => $configuration['to'], 'timezone' => $configuration['timezone'],
                'branch_id' => (int) $configuration['branch_id'], 'actor_id' => $current->id, 'auth_version' => $current->mfa_version,
                'contract_revision' => $license['revision'], 'contract_source' => $license['source'],
                'historical_at' => $historical->toISOString(), 'commercial_clock' => 'real_execution_time'];
            try {
                return app(BranchAccess::class)->run($current, fn () => Carbon::withTestNow($historical,
                    fn () => CarbonImmutable::withTestNow($historical, $operation)));
            } finally {
                self::$scope = null;
                config(['broadcasting.default' => $broadcast]);
                $previous ? Auth::setUser($previous) : Auth::forgetUser();
            }
        });
    }
}
