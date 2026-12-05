<?php

namespace App\Domains\Customers;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerMembership;
use App\Models\MembershipProgram;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

final class Memberships
{
    public static function authorize(bool $manage = false): void
    {
        Gate::authorize('customers.view');
        Gate::authorize('memberships.view');
        if ($manage) {
            Gate::authorize('memberships.manage');
        }
    }

    public function saveProgram(User $actor, array $data, ?MembershipProgram $program = null): MembershipProgram
    {
        self::authorize(true);
        $branchId = $program?->branch_id ?? $data['branch_id'];
        Branch::findOrFail($branchId);

        return app(IdempotentOperation::class)->run($actor, 'membership.program.'.($program?->id ?? 'new'), $data, MembershipProgram::class, function ($data) use ($actor, $program, $branchId) {
            abort_unless(Branch::findOrFail($branchId)->is_active, 409, 'La sucursal está inactiva.');
            if ($program) {
                $program = MembershipProgram::whereKey($program->id)->lockForUpdate()->firstOrFail();
                abort_unless($program->revision === (int) $data['revision'], 409, 'El programa cambió. Actualiza sus datos.');
                $program->revision++;
            } else {
                abort_if(MembershipProgram::where('branch_id', $branchId)->where('code', $data['code'])->exists(), 422, 'El código ya está registrado, incluso si está archivado.');
                $program = new MembershipProgram(['branch_id' => $branchId, 'code' => $data['code'], 'revision' => 1]);
            }
            if ($data['is_active'] && (! $program->exists || ! $program->is_active)) {
                abort_if(MembershipProgram::where('branch_id', $branchId)->where('is_active', true)->count() >= 100, 422, 'Máximo 100 programas activos por sucursal.');
            }
            $program->fill(['name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => $data['is_active'], 'actor_id' => $actor->id]);
            $program->save();
            Audit::record('customer.membership.program_saved', 'Se guardó un programa sin modificar membresías anteriores ni generar cobros.', $actor, ['membership_program_id' => $program->id, 'revision' => $program->revision, 'reason' => $data['reason']]);

            return $program;
        });
    }

    public function record(User $actor, Customer $customer, array $data): CustomerMembership
    {
        self::authorize(true);

        return app(IdempotentOperation::class)->run($actor, 'customer.membership.'.$customer->id, $data, CustomerMembership::class, function ($data) use ($actor, $customer) {
            $customer = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            abort_unless($customer->revision === (int) $data['revision'], 409, 'El cliente cambió. Actualiza antes de guardar.');
            $zone = $actor->tenant()->firstOrFail()->timezone;
            abort_unless($zone === $data['expected_timezone'], 409, 'La zona horaria cambió. Actualiza el formulario.');
            $previous = CustomerMembership::where('customer_id', $customer->id)->latest('id')->first();
            if ($data['action'] === 'enroll') {
                abort_unless($customer->is_active && Branch::findOrFail($customer->branch_id)->is_active, 409, 'El cliente o la sucursal está inactivo.');
                $program = MembershipProgram::where('branch_id', $customer->branch_id)->whereKey($data['membership_program_id'])->lockForUpdate()->firstOrFail();
                abort_unless($program->is_active && $program->revision === (int) $data['program_revision'], 409, 'El programa cambió o está archivado. Vuelve a seleccionarlo.');
                $until = $data['valid_until'] ?? null;
                abort_if($until !== null && $until < CarbonImmutable::now($zone)->toDateString(), 422, 'La vigencia no puede finalizar antes de hoy.');
                $snapshot = $program->only('id', 'revision', 'code', 'name', 'description');
            } else {
                abort_unless($previous && $previous->action === 'enroll', 409, 'No hay una asignación que pueda cancelarse.');
                $snapshot = $previous->program_snapshot;
                $until = $previous->valid_until;
                $zone = $previous->timezone;
            }
            $customer->revision++;
            $customer->save();
            $record = CustomerMembership::create(['branch_id' => $customer->branch_id, 'customer_id' => $customer->id, 'membership_program_id' => $snapshot['id'], 'actor_id' => $actor->id, 'previous_id' => $previous?->id, 'customer_revision' => $customer->revision, 'action' => $data['action'], 'program_snapshot' => $snapshot, 'valid_until' => $until, 'timezone' => $zone, 'reason' => $data['reason'], 'created_at' => now()]);
            Audit::record('customer.membership.'.$data['action'], 'Se registró un cambio de membresía, sin cobros ni descuentos automáticos.', $actor, ['customer_id' => $customer->id, 'customer_membership_id' => $record->id, 'previous_id' => $record->previous_id, 'reason' => $data['reason']]);

            return $record;
        });
    }

    public function state(?CustomerMembership $membership): string
    {
        if (! $membership) {
            return 'none';
        }
        if ($membership->action === 'cancel') {
            return 'cancelled';
        }

        return $membership->valid_until !== null && $membership->valid_until < CarbonImmutable::now($membership->timezone)->toDateString() ? 'expired' : 'active';
    }
}
