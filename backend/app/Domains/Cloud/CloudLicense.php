<?php

namespace App\Domains\Cloud;

use App\Domains\Development\HistoricalSimulation;
use App\Models\CloudSubscription;
use App\Models\CloudSubscriptionEvent;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CloudLicense
{
    public static function forCompany(int $tenantId): array
    {
        if (OfflineOperationalContext::requested()) {
            return OfflineOperationalContext::license($tenantId);
        }
        if (HistoricalSimulation::requiresCommercialClock()) {
            return HistoricalSimulation::commercial($tenantId, fn () => self::forCompany($tenantId));
        }

        return DB::transaction(function () use ($tenantId) {
            $tenant = Tenant::findOrFail($tenantId);
            $now = CarbonImmutable::now();
            $base = ['payment_capability_catalog' => CloudPaymentCapabilities::AVAILABLE, 'payment_usage' => CloudPaymentCapabilities::usage($tenant->id), 'module_catalog' => CloudModules::AVAILABLE, 'company_timezone' => $tenant->timezone, 'evaluated_at' => $now->toISOString(), 'company_status' => $tenant->status, 'commercial_access_state' => CompanyAccess::state($tenant->id)['state'], 'operational_restrictions_applied' => false];
            $root = CloudSubscription::where('tenant_id', $tenant->id)->first();
            if (! $root) {
                return [...$base, 'mode' => 'legacy', 'coverage_state' => 'legacy_without_contract', 'contract_id' => null, 'revision' => null, 'continuation' => null, 'source' => null, 'base_terms' => null, 'exceptions' => [], 'terms' => null];
            }
            $events = CloudSubscriptionEvent::where('tenant_id', $tenant->id)->where('cloud_subscription_id', $root->id);
            $latest = (clone $events)->latest('revision')->firstOrFail();
            $period = (clone $events)->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->latest('revision')->first();
            $state = CloudSubscriptionState::snapshot($root, $latest);
            $grace = $state['grace'];
            $hasGrace = ! $period && $grace && (int) $grace['source_event_id'] === $latest->id && $now->gte(CarbonImmutable::parse($grace['starts_at'])) && $now->lt(CarbonImmutable::parse($grace['ends_at']));
            $source = $period ?? ($hasGrace ? $latest : null);
            $coverage = $period ? ($period->cycle === 'trial' ? 'trial' : 'active') : ($hasGrace ? 'grace' : ($latest->starts_at->gt($now) ? 'scheduled' : 'expired'));
            $reference = null;
            $terms = null;
            if ($source) {
                $conditions = $source->conditions;
                if ($source->schema_version !== 1 || ! is_array($conditions['modules'] ?? null)) {
                    $coverage = 'unsupported_contract';
                } else {
                    $modules = [];
                    foreach ($conditions['modules'] as $module) {
                        if (! is_string($module)) {
                            $coverage = 'unsupported_contract';
                            break;
                        }
                        $modules[] = ['code' => $module, 'label' => is_string($conditions['module_labels'][$module] ?? null) ? $conditions['module_labels'][$module] : $module, 'available_in_application' => array_key_exists($module, CloudModules::AVAILABLE)];
                    }
                    if ($coverage !== 'unsupported_contract') {
                        $limits = [];
                        foreach (['branch', 'employee', 'terminal', ...array_keys(CloudPaymentCapabilities::LIMITS)] as $kind) {
                            $value = $conditions[$kind.'_limit'] ?? null;
                            $validNumber = (is_int($value) || (is_string($value) && preg_match('/\A[0-9]{1,7}\z/', $value))) && (int) $value >= 1 && (int) $value <= 1000000;
                            $unlimited = ($conditions[$kind.'_unlimited'] ?? false) === true;
                            $configured = ($unlimited && $value === null) || (! $unlimited && $validNumber);
                            $limits[$kind] = ['configured' => $configured, 'unlimited' => $configured && $unlimited, 'limit' => $configured && ! $unlimited ? (int) $value : null];
                        }
                        $terms = ['payment_capabilities' => CloudPaymentCapabilities::fromConditions($conditions), 'plan_id' => $source->cloud_plan_id, 'plan_version_id' => $source->cloud_plan_version_id, 'plan_name' => is_string($conditions['name'] ?? null) ? $conditions['name'] : null, 'modules' => $modules, 'limits' => $limits];
                        $reference = ['kind' => $hasGrace ? 'grace' : 'period', 'period_id' => $source->id, 'grace_id' => $hasGrace ? $grace['id'] : null, 'starts_at' => $hasGrace ? $grace['starts_at'] : $source->starts_at->toISOString(), 'ends_at' => $hasGrace ? $grace['ends_at'] : $source->ends_at->toISOString(), 'timezone' => $hasGrace ? $grace['timezone'] : $source->timezone];
                    }
                }
            }

            $baseTerms = $terms;
            $exceptions = [];
            if ($terms && $source) {
                $applied = CloudLicenseExceptions::apply($terms, $tenant->id, $root->id, $source->id, $now);
                $terms = $applied['terms'];
                $exceptions = $applied['active'];
                if ($terms === null) {
                    $coverage = 'unsupported_contract';
                }
            }

            $terms = CloudModuleDependencies::effective($terms);

            return [...$base, 'mode' => 'subscription', 'coverage_state' => $coverage, 'contract_id' => $root->public_id, 'revision' => $state['revision'], 'continuation' => $state['continuation'], 'source' => $reference, 'base_terms' => $baseTerms, 'exceptions' => $exceptions, 'terms' => $terms];
        });
    }
}
