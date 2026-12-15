<?php

namespace App\Domains\Development;

use App\Domains\Cloud\CloudLicense;
use App\Domains\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

final class RestaurantSimulationPreflight
{
    public function inspect(array $data): array
    {
        if (! app()->environment(['local', 'testing']) || app()->configurationIsCached()) {
            throw new LogicException('Planificacion permitida solo en desarrollo/pruebas sin configuracion cacheada.');
        }
        $connection = DB::connection();
        if (app()->environment('testing')) {
            require_once base_path('../scripts/lib/NexoraTestDatabaseIdentity.php');
            $identity = \NexoraTestDatabaseIdentity::inspect($connection);
            if (getenv('NEXORA_ISOLATED_DATABASE') !== $connection->getDatabaseName()) {
                throw new LogicException('Usa el runner aislado3320.');
            }
        } else {
            require_once base_path('../scripts/lib/NexoraDatabaseIdentity.php');
            $identity = \NexoraDatabaseIdentity::inspect($connection);
        }
        $tenant = $connection->table('tenants')->where('id', $data['tenant'])->where('name', 'Louis Pizza')->first(['id', 'timezone']);
        if ((int) $data['tenant'] !== 1 || ! $tenant || $connection->table('tenants')->where('name', 'Louis Pizza')->count() !== 1) {
            throw new LogicException('La empresa debe ser Louis Pizza existente, tenant1, sin ambiguedad.');
        }
        $branch = $connection->table('branches')->where('tenant_id', 1)->where('id', $data['branch'])->where('is_active', true)->first(['id']);
        if (! $branch) {
            throw new LogicException('Sucursal activa no valida para Louis Pizza.');
        }
        $realNow = CarbonImmutable::now();
        $plan = app(RestaurantSimulationPlan::class)->build($data, $tenant->timezone, $realNow);
        $first = CarbonImmutable::parse($data['from'].' 10:00:00', $tenant->timezone);
        // Process-local read-only sample. Never changes the OS clock or another request.
        $license = app(TenantContext::class)->run(1, fn () => CarbonImmutable::withTestNow($first,
            fn () => CloudLicense::forCompany(1)));
        $blockers = [];
        if (! in_array($license['coverage_state'], ['legacy_without_contract', 'active', 'trial', 'grace'], true)) {
            $blockers[] = ['code' => 'historical_commercial_coverage', 'sample_at' => $first->toISOString(), 'coverage_state' => $license['coverage_state'],
                'message' => 'La cobertura comercial no permite comenzar el periodo historico. No se omitiran sus validaciones.'];
        }
        $free = disk_free_space(base_path('../.runtime'));
        if ($free === false || $free < 5 * 1024 ** 3) {
            $blockers[] = ['code' => 'disk_space', 'message' => 'Se requieren al menos5GiB libres como reserva tecnica.'];
        }
        $counts = [];
        foreach (['products', 'product_variants', 'inventory_items', 'recipes', 'customers', 'users', 'suppliers', 'purchase_orders', 'orders', 'sales', 'payments', 'sale_refunds', 'cash_sessions', 'inventory_movements', 'dining_reservations'] as $table) {
            $counts[$table] = $connection->table($table)->where('tenant_id', 1)->count();
        }
        $periods = $connection->table('cloud_subscription_events')->where('tenant_id', 1)->orderBy('revision')->get(['starts_at', 'ends_at'])->map(fn ($row) => [
            'starts_at_utc' => CarbonImmutable::parse($row->starts_at, 'UTC')->toISOString(), 'ends_at_utc' => CarbonImmutable::parse($row->ends_at, 'UTC')->toISOString()])->all();

        return ['plan' => $plan, 'preflight' => ['database_port' => $identity['port'], 'free_disk_bytes' => $free, 'existing_counts' => $counts, 'commercial_periods' => $periods,
            'blockers' => $blockers, 'historical_check' => 'first_operation_sample_only_not_full_execution_approval'],
            'business_records_written' => 0, 'execution_implemented' => false,
            'pending' => ['domain_executor_and_resume_journal', 'isolated_operational_pilot', 'verified_backup_before_main_generation', 'historical_coverage_resolution_if_blocked']];
    }
}
