<?php

namespace App\Http\Middleware;

use App\Domains\Cloud\OfflineOperationAccess;
use App\Domains\Cloud\OfflineOperationalContext;
use App\Domains\Identity\LocalIdentity;
use Closure;
use Illuminate\Http\Request;

final class EnsureLocalIdentity
{
    public function handle(Request $r, Closure $next): mixed
    {
        if (config('local_server.identity_experiment') && ! $r->is('api/v1/auth/logout')) {
            $identity = app(LocalIdentity::class);
            $r->attributes->set('local_identity', $r->is('api/v1/auth/mfa/enable') && $r->session()->has('local_mfa_setup') ? $identity->authorizeMfaSetup($r) : $identity->authorize($r));
            if (OfflineOperationalContext::requested() && ! $r->is('api/v1/auth/*', 'api/v1/local-network/*')) {
                OfflineOperationAccess::security($r->user(), ! $r->isMethodSafe());
            }
        }

        return $next($r);
    }
}
