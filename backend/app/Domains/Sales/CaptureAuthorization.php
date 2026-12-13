<?php

namespace App\Domains\Sales;

use App\Models\CashSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CaptureAuthorization
{
    // Server-owned snapshots only; this is never a request DTO or an Auth session.
    public function user(array $context): User
    {
        $actor = User::where('tenant_id', $context['tenant_id'])->findOrFail($context['created_by']);
        abort_unless($actor->tenant()->where('status', 'active')->exists(), 403, 'La empresa no esta activa.');
        abort_unless($actor->is_active && $actor->mfa_version === (int) $context['actor_mfa_version'] && $actor->canAccessBranch((int) $context['branch_id']), 403, 'La autorizacion de caja termino.');
        Gate::forUser($actor)->authorize('payments.evidence.upload');
        Gate::forUser($actor)->authorize('sales.collect');
        $fingerprint = $context['session_fingerprint'];
        if ($fingerprint !== null) {
            $live = DB::table('sessions')->where('user_id', $actor->id)->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())->pluck('id')->contains(fn ($id) => hash_equals($fingerprint, hash_hmac('sha256', $id, config('app.key'))));
            abort_unless($live, 403, 'La sesion de caja ya termino.');
            abort_if(DB::table('screen_locks')->where('tenant_id', $context['tenant_id'])->where('user_id', $actor->id)->where('session_hash', $fingerprint)->exists(), 423, 'La caja esta bloqueada.');
        } else {
            abort_unless(app()->environment('testing'), 403, 'Se requiere una sesion de caja vigente.');
        }
        $cash = CashSession::withoutGlobalScopes()->where('tenant_id', $context['tenant_id'])->findOrFail($context['cash_session_id']);
        abort_unless($cash->status === 'open' && $cash->branch_id === (int) $context['branch_id'] && $cash->currency === $context['currency'], 409, 'La caja ya cerro.');

        return $actor;
    }
}
