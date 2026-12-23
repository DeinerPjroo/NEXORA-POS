<?php

namespace App\Http\Middleware;

use App\Domains\Identity\LocalIdentity;
use Closure;
use Illuminate\Http\Request;

final class EnsureLocalIdentity
{
    public function handle(Request $r, Closure $next): mixed
    {
        if (config('local_server.identity_experiment') && ! $r->is('api/v1/auth/logout')) {
            $r->attributes->set('local_identity', app(LocalIdentity::class)->authorize($r));
        }

        return $next($r);
    }
}
