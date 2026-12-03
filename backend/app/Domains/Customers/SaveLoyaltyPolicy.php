<?php

namespace App\Domains\Customers;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\LoyaltyPolicy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

final class SaveLoyaltyPolicy
{
    public static function authorize(bool $manage = false): void
    {
        Gate::authorize('customers.view');
        Gate::authorize('loyalty.view');
        if ($manage) {
            Gate::authorize('loyalty.manage');
        }
    }

    public function execute(User $actor, array $data): LoyaltyPolicy
    {
        self::authorize(true);
        Branch::findOrFail($data['branch_id']);

        return app(IdempotentOperation::class)->run($actor, 'customer.loyalty.policy', $data, LoyaltyPolicy::class, function ($data) use ($actor) {
            $branch = Branch::findOrFail($data['branch_id']);
            abort_unless($branch->is_active, 409, 'La sucursal esta inactiva.');
            $latest = LoyaltyPolicy::where('branch_id', $branch->id)->orderByDesc('revision')->first();
            abort_unless(($latest?->revision ?? 0) === (int) $data['revision'], 409, 'Las reglas cambiaron. Actualiza antes de guardar.');
            $company = $actor->tenant()->firstOrFail();
            abort_unless($company->currency === $data['currency'] && $company->timezone === $data['expected_timezone'], 409, 'La moneda o zona horaria cambio. Actualiza el formulario.');
            $step = bcadd($data['step_amount'], '0', 4);
            $enabled = filter_var($data['is_enabled'], FILTER_VALIDATE_BOOLEAN);
            abort_unless(bccomp($step, '0.01', 4) >= 0 && bccomp($step, '999999999999.99', 4) <= 0 && (int) $data['points_per_step'] >= 1 && (int) $data['points_per_step'] <= 1000000, 422, 'Indica un importe positivo y puntos entre 1 y 1000000.');
            $now = CarbonImmutable::now(config('app.timezone'))->startOfSecond();
            // Vigencia futura con segundos completos: nunca cambia una venta ya creada.
            $effective = $now->addMinute()->startOfMinute();
            $policy = LoyaltyPolicy::create(['branch_id' => $branch->id, 'actor_id' => $actor->id, 'revision' => ($latest?->revision ?? 0) + 1, 'schema_version' => 1, 'is_enabled' => $enabled, 'step_amount' => $step, 'points_per_step' => (int) $data['points_per_step'], 'rounding' => 'floor_steps', 'basis' => 'product_net_ex_tax', 'currency' => $company->currency, 'timezone' => $company->timezone, 'effective_at' => $effective, 'created_at' => $now, 'reason' => $data['reason']]);
            Audit::record('customer.loyalty.policy_saved', 'Se registro una regla prospectiva de fidelizacion, sin registrar ni canjear puntos.', $actor, ['loyalty_policy_id' => $policy->id, 'branch_id' => $branch->id, 'revision' => $policy->revision, 'reason' => $data['reason']]);

            return $policy;
        });
    }
}
