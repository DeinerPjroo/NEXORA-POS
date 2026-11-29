<?php

namespace App\Domains\Orders;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\DeliveryPolicy;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class SaveDeliveryDeadline
{
    public function execute(User $actor, array $data): DeliveryPolicy
    {
        Gate::authorize('deliveries.configure');
        Branch::findOrFail($data['branch_id']);

        return app(IdempotentOperation::class)->run($actor, 'delivery.deadline.'.$data['branch_id'], $data, DeliveryPolicy::class, function ($data) use ($actor) {
            $branch = Branch::findOrFail($data['branch_id']);
            abort_unless($branch->is_active, 409, 'La sucursal esta inactiva.');
            $policy = DeliveryPolicy::where('branch_id', $branch->id)->lockForUpdate()->first();
            abort_unless(($policy?->deadline_revision ?? 0) === (int) $data['revision'], 409, 'El plazo cambio. Actualiza antes de guardar.');
            $policy ??= new DeliveryPolicy(['branch_id' => $branch->id, 'currency' => $actor->tenant()->value('currency'), 'revision' => 1, 'is_enabled' => false, 'default_fee' => '0', 'deadline_revision' => 0]);
            $policy->deadline_minutes = $data['minutes'];
            $policy->deadline_revision++;
            $policy->save();
            Audit::record('delivery.deadline.saved', 'Se configuro el plazo para nuevos domicilios.', $actor, ['policy_id' => $policy->id, 'revision' => $policy->deadline_revision, 'minutes' => $policy->deadline_minutes, 'reason' => $data['reason']]);

            return $policy;
        });
    }
}
