<?php

use App\Domains\Cloud\OfflineOperationalContext;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

// Read-only diagnosis: no kernel bootstrap, database connection or runtime start.
require __DIR__.'/../backend/vendor/autoload.php';
$app = new Application(realpath(__DIR__.'/../backend'));
Facade::setFacadeApplication($app);
Auth::swap(new class
{
    public function user()
    {
        return null;
    }
});
if (getenv('NEXORA_OFFLINE_FINANCIAL_TEST')) {
    throw new RuntimeException('Run diagnosis without financial scope flags.');
}
$rejected = false;
try {
    OfflineOperationalContext::snapshot(1);
} catch (HttpException $e) {
    $rejected = $e->getStatusCode() === 403;
}
if (! $rejected) {
    throw new RuntimeException('Expected null CLI actor rejection.');
}
$process = new Process([PHP_BINARY, '-r', 'usleep(3000000);']);
$process->setTimeout(null)->start();
usleep(1200000);
$lifetimeTimeout = false;
try {
    $process->setTimeout(1)->wait();
} catch (ProcessTimedOutException $e) {
    $lifetimeTimeout = true;
} finally {
    if ($process->isRunning()) {
        $process->stop();
    }
}
if (! $lifetimeTimeout) {
    throw new RuntimeException('Expected total-lifetime timeout.');
}
$console = (require __DIR__.'/lib/b4-console-directed.php')($app);
echo json_encode(['passed' => true, 'database_connections' => 0, 'runtime_started' => false, 'null_authenticated_cli_actor_snapshot_status' => 403, 'set_timeout_counts_total_process_lifetime' => true, 'console_correction' => $console], JSON_THROW_ON_ERROR).PHP_EOL;
