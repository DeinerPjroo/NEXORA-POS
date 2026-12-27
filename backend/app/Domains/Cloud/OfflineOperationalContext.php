<?php

namespace App\Domains\Cloud;

use App\Domains\Identity\OfflineLicenseLedger;
use App\Domains\Identity\OfflineRuntimeLicense;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// An explicitly scoped testing authority, not a license or production writer/fencing.
final class OfflineOperationalContext
{
    private static ?OfflineLicenseLedger $ledger = null;

    private static ?User $actor = null;

    private static int $until = 0;

    public static function requested(): bool
    {
        return config('local_server.identity_experiment') && (getenv('NEXORA_LOCAL_COMMERCIAL_ROOT') || getenv('NEXORA_OFFLINE_FINANCIAL_TEST') === '6-B4-D');
    }

    private static function laboratory(): void
    {
        abort_unless(PHP_SAPI === 'cli' && app()->environment('testing') && getenv('NEXORA_OFFLINE_FINANCIAL_TEST') === '6-B4-D', 403, 'No financial offline authority.');
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        \NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        $m = \NexoraEvaluationDatabaseIdentity::runManifest(DB::getDatabaseName(), true);
        abort_unless(($m['local_financial'] ?? false) && in_array($m['filter'], ['OfflineOperationalIntegrationTest', 'LocalCommercialRuntimeTest', 'OfflineOperationalConcurrencyTest::test_concurrent_expired_payments_preserve_balance_and_idempotency'], true), 403);
    }

    public static function forTest(User $actor, OfflineLicenseLedger $ledger, callable $fn): mixed
    {
        self::laboratory();
        abort_if(self::$ledger !== null, 409, 'Nested financial authority denied.');
        $snapshot = $ledger->authorizedSnapshot($actor);
        abort_unless(isset($snapshot['claims']) && $snapshot['claims']['tenant_uuid'] === $actor->tenant->public_id, 403);
        self::$ledger = $ledger;
        self::$actor = $actor;
        self::$until = hrtime(true) + 900000000000;
        try {
            return $fn();
        } finally {
            self::$ledger = null;
            self::$actor = null;
            self::$until = 0;
        }
    }

    public static function financialAuthority(): bool
    {
        if (! self::$ledger || ! self::$actor || hrtime(true) > self::$until) {
            return false;
        }
        self::laboratory();

        return true;
    }

    public static function snapshot(int $tenant): array
    {
        if (self::$ledger) {
            abort_unless(self::$actor->tenant_id === $tenant && self::financialAuthority(), 403);

            try {
                if (getenv('NEXORA_LOCAL_COMMERCIAL_ROOT')) {
                    // Keep the runtime's sealed receipt floor and live key trust
                    // on every operation, including the ephemeral CLI scope.
                    return app(OfflineRuntimeLicense::class)->forEmployee(self::$actor);
                }

                return self::$ledger->authorizedSnapshot(self::$actor);
            } catch (\DomainException|\InvalidArgumentException $e) {
                return ['status' => 'restricted', 'can_start' => false];
            }
        }
        abort_if(getenv('NEXORA_OFFLINE_FINANCIAL_TEST') === '6-B4-D', 403, 'No scoped laboratory authority.');
        $actor = Auth::user();
        abort_unless($actor instanceof User && $actor->tenant_id === $tenant, 403);

        return app(OfflineRuntimeLicense::class)->forEmployee($actor);
    }

    public static function license(int $tenant): array
    {
        $s = self::snapshot($tenant);
        $c = $s['claims'] ?? null;
        abort_unless($c && ! in_array($s['status'], ['revoked', 'quarantined', 'restricted', 'pending_or_interrupted', 'web_only', 'permanent_not_enabled'], true), 423, 'Offline security or deployment restriction.');
        $limits = [];
        foreach ($c['budgets'] as $kind => $amount) {
            $limits[$kind] = ['configured' => true, 'unlimited' => false, 'limit' => $amount];
        }
        $terms = ['plan_id' => $c['plan']['id'], 'plan_version_id' => $c['plan']['version_id'], 'plan_name' => $c['plan']['name'], 'modules' => array_map(fn ($code) => ['code' => $code, 'label' => CloudModules::AVAILABLE[$code], 'available_in_application' => true], $c['modules']), 'payment_capabilities' => array_map(fn ($code) => ['code' => $code, 'label' => CloudPaymentCapabilities::AVAILABLE[$code], 'available_in_application' => true], $c['payment_capabilities']), 'limits' => $limits];

        return ['offline_local' => $s, 'mode' => 'subscription', 'coverage_state' => $s['status'] === 'active' ? 'active' : ($s['status'] === 'scheduled' ? 'scheduled' : 'expired'), 'terms' => $terms, 'base_terms' => $terms, 'exceptions' => [], 'contract_id' => $c['contract_uuid'], 'revision' => $c['commercial_revision'], 'company_status' => 'active', 'commercial_access_state' => CompanyAccess::state($tenant)['state'], 'source' => ['starts_at' => gmdate('c', $c['not_before']), 'ends_at' => gmdate('c', $c['expires_at'])], 'continuation' => null, 'evaluated_at' => now()->toISOString(), 'operational_restrictions_applied' => true, 'module_catalog' => CloudModules::AVAILABLE, 'payment_capability_catalog' => CloudPaymentCapabilities::AVAILABLE, 'payment_usage' => CloudPaymentCapabilities::usage($tenant)];
    }
}
