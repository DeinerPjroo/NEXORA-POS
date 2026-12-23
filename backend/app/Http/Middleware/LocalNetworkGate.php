<?php

namespace App\Http\Middleware;

use App\Domains\Identity\LocalNetwork;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LocalNetworkGate
{
    public function handle(Request $r, Closure $next): mixed
    {
        if (! config('local_server.network')) {
            return $next($r);
        }
        abort_unless((string) config('database.connections.mysql.port') === '3322' && preg_match('/\Anexora_test_[a-f0-9]{16}\z/', DB::getDatabaseName()) && getenv('NEXORA_LAN_SANDBOX') === '6-B2', 503);
        if (config('local_server.identity_experiment') && $r->is('api/v1/cloud/*')) {
            abort(404);
        }
        if ($r->path() === 'up') {
            return $next($r);
        }
        $secret = (string) config('local_server.proxy_secret');
        abort_unless(strlen($secret) === 64 && hash_equals($secret, (string) $r->header('X-Nexora-Local-Proxy')), 403, 'Accede por el servidor HTTPS autorizado.');
        $r->server->set('HTTPS', 'on');
        config(['sanctum.stateful' => [$r->getHttpHost()], 'app.url' => 'https://'.$r->getHttpHost(), 'nexora.frontend_url' => 'https://'.$r->getHttpHost(), 'local_server.public_url' => 'https://'.$r->getHttpHost()]);
        if ($ip = $r->header('X-Nexora-Peer-IP')) {
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                $r->server->set('REMOTE_ADDR', $ip);
            }
        }
        if (! $r->isMethodSafe()) {
            abort_unless($r->header('Origin') === 'https://'.$r->getHttpHost(), 403, 'Origen local no autorizado.');
        }
        if (config('local_server.identity_experiment') && $r->is('api/v1/auth/register', 'api/v1/auth/forgot-password', 'api/v1/auth/reset-password')) {
            abort(403, 'Recuperacion o alta offline no autorizada.');
        }
        if ($r->is('api/v1/auth/*', 'sanctum/*', 'api/v1/local-network/*')) {
            return $next($r);
        }
        abort_unless(app(LocalNetwork::class)->device($r->cookie(LocalNetwork::COOKIE)), 403, 'Vincula este dispositivo antes de acceder a la operacion.');

        return $next($r);
    }
}
