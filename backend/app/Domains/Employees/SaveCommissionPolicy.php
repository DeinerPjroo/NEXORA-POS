<?php

namespace App\Domains\Employees;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\CommissionPolicy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

final class SaveCommissionPolicy
{
    public static function authorize(bool $manage = false): void
    {
        Gate::authorize('team.view');
        Gate::authorize('commissions.view');
        if ($manage) {
            Gate::authorize('commissions.manage');
        }
    }

    public function execute(User $actor, array $data): CommissionPolicy
    {
        self::authorize(true);
        Branch::findOrFail($data['branch_id']);

        return app(IdempotentOperation::class)->run($actor, 'employee.commission.policy', $data, CommissionPolicy::class, function ($data) use ($actor) {
            $branch = Branch::findOrFail($data['branch_id']);
            abort_unless($branch->is_active, 409, 'La sucursal esta inactiva.');
            $latest = CommissionPolicy::where('branch_id', $branch->id)->orderByDesc('revision')->first();
            abort_unless(($latest?->revision ?? 0) === (int) $data['revision'], 409, 'Las reglas cambiaron. Actualiza antes de guardar.');
            $company = $actor->tenant()->firstOrFail();
            abort_unless($company->currency === $data['currency'] && $company->timezone === $data['expected_timezone'], 409, 'La moneda o zona horaria cambio. Actualiza el formulario.');
            $percentage = bcadd($data['percentage'], '0', 4);
            $enabled = filter_var($data['is_enabled'], FILTER_VALIDATE_BOOLEAN);
            abort_unless(bccomp($percentage, '0', 4) >= 0 && bccomp($percentage, '100', 4) <= 0 && (! $enabled || bccomp($percentage, '0', 4) > 0), 422, 'Indica un porcentaje entre 0 y 100; para habilitarlo debe ser mayor que cero.');
            $now = CarbonImmutable::now(config('app.timezone'))->startOfSecond();
            // Vigencia futura con segundos completos: nunca cambia una venta ya creada.
            $effective = $now->addMinute()->startOfMinute();
            $policy = CommissionPolicy::create(['branch_id' => $branch->id, 'actor_id' => $actor->id, 'revision' => ($latest?->revision ?? 0) + 1, 'schema_version' => 1, 'is_enabled' => $enabled, 'percentage' => $percentage, 'basis' => 'product_net_ex_tax', 'attribution' => $data['attribution'], 'currency' => $company->currency, 'timezone' => $company->timezone, 'effective_at' => $effective, 'created_at' => $now, 'reason' => $data['reason']]);
            Audit::record('employee.commission.policy_saved', 'Se registro una regla prospectiva de comisiones, sin generar liquidacion ni pago.', $actor, ['commission_policy_id' => $policy->id, 'branch_id' => $branch->id, 'revision' => $policy->revision, 'reason' => $data['reason']]);

            return $policy;
        });
    }
}
