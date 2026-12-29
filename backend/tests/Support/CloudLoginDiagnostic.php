<?php

namespace Tests\Support;

use App\Domains\Identity\Totp;
use App\Models\CloudUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

trait CloudLoginDiagnostic
{
    private function runCloudLoginDiagnostic(): void
    {
        require_once base_path('../scripts/lib/B4Supervision.php');
        $c = \B4Supervision::assertRunning('login-diagnostic');
        $dir = $c['directory'];
        $t = json_decode(file_get_contents($dir.'/transport.private.json'), true, 32, JSON_THROW_ON_ERROR);
        $storage = $dir.'/cloud-storage';
        foreach (['logs', 'framework/sessions', 'framework/cache/data', 'framework/views', 'bootstrap'] as $part) {
            mkdir($storage.'/'.$part, 0700, true);
        }
        $password = bin2hex(random_bytes(24));
        $recovery = strtoupper(bin2hex(random_bytes(16)));
        $actor = CloudUser::create(['name' => 'SIMULADO diagnostico Cloud', 'email' => Str::uuid().'@example.test', 'password' => $password, 'role' => 'owner', 'is_active' => true, 'auth_version' => 1, 'mfa_revision' => 1, 'mfa_enabled_at' => now(), 'mfa_secret' => app(Totp::class)->secret(), 'mfa_recovery_hashes' => [hash('sha256', $recovery)]]);
        $sql = config('database.connections.mysql');
        $cache = '../.runtime/'.basename($dir).'/cloud-storage/bootstrap';
        $origin = 'https://127.0.0.1:5470';
        $environment = [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => config('app.key'),
            'APP_URL' => $origin, 'FRONTEND_URL' => $origin, 'SANCTUM_STATEFUL_DOMAINS' => '127.0.0.1:5470',
            'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3322',
            'DB_DATABASE' => DB::getDatabaseName(), 'DB_USERNAME' => $sql['username'], 'DB_PASSWORD' => $sql['password'],
            'NEXORA_EVAL_RUN_TOKEN' => getenv('NEXORA_EVAL_RUN_TOKEN'), 'NEXORA_SQL_EVALUATION' => '6-A2', 'NEXORA_ISOLATED_DATABASE' => DB::getDatabaseName(),
            'NEXORA_COMMERCIAL_LOCAL_SANDBOX' => '6-B4', 'NEXORA_OFFLINE_CUSTODY_PROVIDER' => 'experimental_encrypted_db',
            'SESSION_DRIVER' => 'database', 'SESSION_SECURE_COOKIE' => 'true', 'CACHE_STORE' => 'database',
            'MAIL_MAILER' => 'array', 'BROADCAST_CONNECTION' => 'null', 'QUEUE_CONNECTION' => 'database',
            'APP_CONFIG_CACHE' => $cache.'/config.php', 'APP_SERVICES_CACHE' => $cache.'/services.php', 'APP_PACKAGES_CACHE' => $cache.'/packages.php',
            'NEXORA_BLOCK_EXTERNAL_HTTP' => '1', 'LOG_CHANNEL' => 'null',
        ];
        foreach (['NEXORA_B4_ATTEMPT', 'NEXORA_B4_DIAGNOSTIC', 'NEXORA_B4_SUPERVISION_FILE', 'NEXORA_B4_SUPERVISION_ID', 'NEXORA_B4_SUPERVISION_SHA256'] as $key) {
            $environment[$key] = getenv($key);
        }
        $file = $dir.'/cloud-http.private.json';
        file_put_contents($file, json_encode(['role' => 'b4-cloud-exchange', 'port' => 5470, 'host' => '127.0.0.1:5470', 'backend' => base_path(), 'storage' => $storage, 'site' => realpath(base_path('../frontend/dist')), 'php' => $t['php'], 'ini' => $t['ini'], 'environment' => $environment, 'tls' => $t['tls']], JSON_THROW_ON_ERROR));
        $server = new Process(['C:/Program Files/nodejs/node.exe', 'local-server/lab-cloud-server.mjs', $file], realpath(base_path('..')));
        $input = new InputStream;
        $server->setInput($input)->setTimeout(null)->start();
        $primary = null;
        try {
            $end = hrtime(true) + 20_000_000_000;
            while (! str_contains($server->getOutput(), 'ready')) {
                if (! $server->isRunning() || hrtime(true) >= $end) {
                    throw new \RuntimeException('Diagnostic HTTPS readiness failed');
                }
                usleep(100000);
            }
            $client = new Process(['C:/Program Files/nodejs/node.exe', 'local-server/lab-cloud-login-client.mjs'], realpath(base_path('..')));
            // Credentials travel only through the owned stdin pipe; never into evidence.
            $client->setInput(json_encode(['origin' => $origin, 'ca' => $t['ca'], 'email' => $actor->email, 'password' => $password, 'credential' => $recovery, 'directory' => $dir], JSON_THROW_ON_ERROR));
            $client->setTimeout(150)->run();
            $this->assertTrue($client->isSuccessful(), 'Minimal Cloud authentication diagnostic; inspect sanitized evidence');
            $this->assertSame(0, DB::table('sales')->count());
            $this->assertSame(0, DB::table('payments')->count());
            $this->assertSame(0, DB::table('orders')->count());
        } catch (\Throwable $error) {
            $primary = $error;
            throw $error;
        } finally {
            MonotonicProcessDrain::preserving($primary, function () use ($server, $input, $file) {
                MonotonicProcessDrain::stop($server, $input, $file.'.closed.json');
            }, function (\Throwable $e) use ($dir) {
                file_put_contents($dir.'/drain-error.json', json_encode(['exception_class' => get_class($e)], JSON_THROW_ON_ERROR));
            });
        }
    }
}
