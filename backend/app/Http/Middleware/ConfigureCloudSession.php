<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class ConfigureCloudSession
{
    public function handle(Request $request, Closure $next)
    {
        $session = config('session');
        $guard = config('auth.defaults.guard');
        // No tenant sessions, cookie, or cached guard may cross this boundary.
        config(['session.driver' => 'database', 'session.lifetime' => 30, 'session.table' => 'cloud_sessions', 'session.cookie' => 'nexora_cloud_session', 'session.path' => '/api/v1/cloud', 'session.same_site' => 'strict', 'session.http_only' => true]);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        app()->forgetInstance('auth.driver');
        Auth::forgetGuards();
        Auth::shouldUse('cloud');
        try {
            return $next($request);
        } finally {
            config(['session' => $session]);
            Auth::forgetGuards();
            Auth::shouldUse($guard);
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
            app()->forgetInstance('auth.driver');
        }
    }
}
