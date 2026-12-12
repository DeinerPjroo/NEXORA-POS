<?php

namespace App\Domains\Identity;

use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\PosTerminal;
use App\Models\PosTerminalBinding;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class PosTerminalBindings
{
    public const COOKIE = 'NEXORA-POS-DEVICE';

    public static function latest(PosTerminal $terminal): ?PosTerminalBinding
    {
        return PosTerminalBinding::where('pos_terminal_id', $terminal->id)->latest('revision')->first();
    }

    public static function credential(PosTerminalBinding $binding): string
    {
        return hash_hmac('sha256', 'nexora-pos-device:v1:'.$binding->tenant_id.':'.$binding->pos_terminal_id.':'.$binding->public_id, config('app.key'));
    }

    public static function record(PosTerminal $terminal, User $actor, string $kind, string $reason): PosTerminalBinding
    {
        $binding = new PosTerminalBinding(['branch_id' => $terminal->branch_id, 'pos_terminal_id' => $terminal->id, 'public_id' => (string) Str::uuid(), 'revision' => $terminal->revision, 'kind' => $kind, 'expires_at' => $kind === 'bound' ? now()->addDays(30) : null, 'reason' => $reason, 'created_by' => $actor->id, 'created_at' => now()]);
        $binding->tenant_id = $terminal->tenant_id;
        $binding->credential_hash = $kind === 'bound' ? hash('sha256', self::credential($binding)) : null;
        $binding->save();
        Audit::record('terminal.binding.'.$kind, 'Se actualizo la vinculacion de una terminal POS.', $actor, ['terminal_id' => $terminal->id, 'binding_id' => $binding->id, 'revision' => $terminal->revision, 'reason' => $reason]);

        return $binding;
    }

    public function execute(User $actor, PosTerminal $terminal, array $data): PosTerminalBinding
    {
        Gate::forUser($actor)->authorize('branches.manage');
        abort_unless($actor->tenant_id === $terminal->tenant_id && $actor->canAccessBranch($terminal->branch_id), 404);

        return app(IdempotentOperation::class)->run($actor, 'terminal.binding.'.$terminal->id, $data, PosTerminalBinding::class, function ($data) use ($actor, $terminal) {
            $actor = User::where('tenant_id', $actor->tenant_id)->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('branches.manage');
            $terminal = PosTerminal::lockForUpdate()->findOrFail($terminal->id);
            abort_unless($actor->canAccessBranch($terminal->branch_id), 403);
            abort_unless($terminal->revision === (int) $data['revision'], 409, 'La terminal cambio. Actualiza antes de continuar.');
            if ($data['action'] === 'bind') {
                abort_unless($terminal->is_active && Branch::findOrFail($terminal->branch_id)->is_active, 422, 'La terminal y su sucursal deben estar activas.');
            } else {
                abort_unless(self::latest($terminal)?->kind === 'bound', 409, 'No hay una vinculacion para revocar.');
            }
            $terminal->revision++;
            $terminal->save();

            return self::record($terminal, $actor, $data['action'] === 'bind' ? 'bound' : 'revoked', $data['reason']);
        });
    }

    public static function current(User $actor, ?string $cookie): ?PosTerminal
    {
        if (! is_string($cookie) || ! preg_match('/\A([a-f0-9-]{36})\.([a-f0-9]{64})\z/D', $cookie, $parts)) {
            return null;
        }
        $binding = PosTerminalBinding::where('public_id', $parts[1])->where('kind', 'bound')->first();
        if (! $binding || ! $binding->expires_at || $binding->expires_at->lte(now()) || ! hash_equals((string) $binding->credential_hash, hash('sha256', $parts[2]))) {
            return null;
        }
        $terminal = PosTerminal::find($binding->pos_terminal_id);
        if (! $terminal || ! $terminal->is_active || ! $actor->canAccessBranch($terminal->branch_id) || ! Branch::find($terminal->branch_id)?->is_active || self::latest($terminal)?->id !== $binding->id) {
            return null;
        }

        return $terminal;
    }
}
