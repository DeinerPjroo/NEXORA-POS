<?php

namespace App\Http\Middleware;

use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class RequireCloudUser
{
    public function handle(Request $request, Closure $next, ?string $permission = null)
    {
        $user = Auth::guard('cloud')->user();
        abort_unless($user instanceof CloudUser && $user->is_active && $request->session()->get('cloud.auth_version') === $user->auth_version, 401, 'La sesion de plataforma no esta disponible.');
        abort_if($user->mfa_enabled_at && $request->session()->get('cloud.mfa_verified') !== $user->auth_version, 401, 'Completa la verificacion MFA de plataforma.');
        if ($permission && ! $user->canAccess($permission)) {
            CloudAuditLog::create(['cloud_user_id' => $user->id, 'action' => 'cloud.authorization.denied', 'context' => ['permission' => $permission], 'created_at' => now()]);
            abort(403, 'No tienes permiso para esta accion de plataforma.');
        }

        return $next($request);
    }
}
