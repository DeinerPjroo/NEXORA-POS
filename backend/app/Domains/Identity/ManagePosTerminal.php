<?php

namespace App\Domains\Identity;

use App\Domains\Cloud\CloudCapacity;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\PosTerminal;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class ManagePosTerminal
{
    public function execute(User $actor, array $data, ?PosTerminal $terminal = null): PosTerminal
    {
        Gate::forUser($actor)->authorize('branches.manage');
        if ($terminal) {
            abort_unless($terminal->tenant_id === $actor->tenant_id && $actor->canAccessBranch($terminal->branch_id), 404);
        }

        return app(IdempotentOperation::class)->run($actor, 'terminal.save.'.($terminal?->id ?? 'new'), $data, PosTerminal::class, function ($data) use ($actor, $terminal) {
            $actor = User::where('tenant_id', $actor->tenant_id)->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('branches.manage');
            $branch = Branch::findOrFail($data['branch_id']);
            abort_unless($actor->canAccessBranch($branch->id), 403);
            $target = $terminal ? PosTerminal::lockForUpdate()->findOrFail($terminal->id) : new PosTerminal;
            if ($terminal) {
                abort_unless($actor->canAccessBranch($target->branch_id), 403);
                abort_unless($target->revision === (int) $data['revision'], 409, 'La terminal cambio. Actualiza antes de guardar.');
                abort_unless($target->branch_id === $branch->id, 422, 'No se puede trasladar una terminal entre sucursales.');
            }
            if ((bool) $data['is_active'] && (! $terminal || ! $target->is_active)) {
                abort_unless($branch->is_active, 422, 'Selecciona una sucursal activa.');
                CloudCapacity::assertTerminalAvailable($actor->tenant_id);
            }
            if (! $terminal) {
                $target->public_id = (string) Str::uuid();
                $target->created_by = $actor->id;
            }
            $target->fill(['branch_id' => $branch->id, 'name' => trim($data['name']), 'is_active' => (bool) $data['is_active'], 'revision' => $terminal ? $target->revision + 1 : 1]);
            $target->save();
            if (! $target->is_active && PosTerminalBindings::latest($target)?->kind === 'bound') {
                PosTerminalBindings::record($target, $actor, 'revoked', 'Terminal desactivada');
            }
            Audit::record('terminal.saved', 'Se actualizo el registro de una terminal POS.', $actor, ['terminal_id' => $target->id, 'branch_id' => $branch->id, 'revision' => $target->revision, 'is_active' => $target->is_active]);

            return $target;
        });
    }
}
