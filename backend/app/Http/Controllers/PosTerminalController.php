<?php

namespace App\Http\Controllers;

use App\Domains\Identity\ManagePosTerminal;
use App\Domains\Identity\PosTerminalBindings;
use App\Models\Branch;
use App\Models\PosTerminal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class PosTerminalController extends Controller
{
    public function index()
    {
        Gate::authorize('branches.view');
        $items = PosTerminal::orderBy('id')->paginate(20);

        return ['data' => $items->getCollection()->map(fn ($t) => self::dto($t)), 'meta' => ['page' => $items->currentPage(), 'last_page' => $items->lastPage()]];
    }

    public function save(Request $request, ManagePosTerminal $service, ?PosTerminal $posTerminal = null)
    {
        Gate::authorize('branches.manage');
        $data = $request->validate(['idempotency_key' => ['required', 'uuid'], 'revision' => [$posTerminal ? 'required' : 'prohibited', 'integer', 'min:1'], 'name' => ['required', 'string', 'max:80', 'regex:/\S/u'], 'branch_id' => ['required', 'integer', 'min:1'], 'is_active' => ['required', 'boolean'], 'tenant_id' => ['prohibited'], 'public_id' => ['prohibited'], 'created_by' => ['prohibited']]);

        return response()->json(['data' => self::dto($service->execute($request->user(), $data, $posTerminal))], $posTerminal ? 200 : 201);
    }

    public function current(Request $request)
    {
        $user = $request->user();
        abort_unless(collect(['branches.view', 'orders.view', 'dining.view', 'kitchen.view', 'cash.view'])->contains(fn ($permission) => $user->hasPermission($permission)), 403);
        $terminal = PosTerminalBindings::current($user, $request->cookie(PosTerminalBindings::COOKIE));

        return ['data' => $terminal ? self::dto($terminal) : null];
    }

    public function binding(Request $request, PosTerminal $posTerminal, PosTerminalBindings $service)
    {
        Gate::authorize('branches.manage');
        $data = $request->validate(['idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'action' => ['required', 'in:bind,revoke'], 'reason' => ['required', 'string', 'min:3', 'max:300'], 'confirmed' => ['required', 'accepted'], 'tenant_id' => ['prohibited'], 'credential' => ['prohibited']]);
        $binding = $service->execute($request->user(), $posTerminal, $data);
        $terminal = $posTerminal->fresh();
        if ($data['action'] === 'bind') {
            abort_unless($terminal->is_active && Branch::findOrFail($terminal->branch_id)->is_active && PosTerminalBindings::latest($terminal)?->id === $binding->id && $binding->expires_at->gt(now()) && hash_equals((string) $binding->credential_hash, hash('sha256', PosTerminalBindings::credential($binding))), 409, 'La vinculacion original ya no esta vigente. Actualiza el registro.');
            $cookie = cookie(PosTerminalBindings::COOKIE, $binding->public_id.'.'.PosTerminalBindings::credential($binding), 0, '/api/v1', null, (bool) config('session.secure'), true, false, 'lax')->withExpires($binding->expires_at);

            return response()->json(['data' => self::dto($terminal)])->withCookie($cookie);
        }

        return ['data' => self::dto($terminal)];
    }

    private static function dto(PosTerminal $terminal): array
    {
        $binding = PosTerminalBindings::latest($terminal);

        return [...$terminal->only(['id', 'public_id', 'branch_id', 'name', 'is_active', 'revision']), 'binding_state' => $binding?->kind === 'bound' && $terminal->is_active ? ($binding->expires_at->isFuture() ? 'linked' : 'expired') : 'unlinked', 'binding_expires_at' => $binding?->kind === 'bound' ? $binding->expires_at->toISOString() : null];
    }
}
