<?php

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/../backend/tests/Support/MonotonicProcessDrain.php';

use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\MonotonicProcessDrain;

$evidence = realpath($argv[1] ?? '');
if (! $evidence || ! str_ends_with(str_replace('\\', '/', $evidence), '/.runtime/b4-final-20261226')) {
    throw new RuntimeException('Private evidence directory required.');
}
$tag = bin2hex(random_bytes(5));
$child = <<<'PHP'
$s=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$s)exit(2);
echo json_encode(['pid'=>getmypid(),'port'=>(int)substr(strrchr(stream_socket_get_name($s,false),':'),1)]).PHP_EOL;flush();
fgets(STDIN);if($argv[2]==='hang')usleep(3000000);
fclose($s);file_put_contents($argv[1],json_encode(['pid'=>getmypid(),'orderly'=>true,'workers'=>$argv[2]==='bad'?1:0]));
PHP;
$checks = [];
foreach (['long', 'hang', 'bad'] as $kind) {
    $receipt = $evidence.'/drain-'.$tag.'-'.$kind.'.json';
    $input = new InputStream;
    $process = new Process([PHP_BINARY, '-r', $child, $receipt, $kind]);
    $process->setInput($input)->setTimeout(null)->start();
    try {
        $deadline = hrtime(true) + 10_000_000_000;
        while (! str_contains($process->getOutput(), "\n")) {
            if (! $process->isRunning() || hrtime(true) > $deadline) {
                throw new RuntimeException('Disposable process did not become ready.');
            }
            usleep(10_000);
        }
        $port = json_decode(trim($process->getOutput()), true, 16, JSON_THROW_ON_ERROR)['port'];
        if ($kind === 'long') {
            $start = hrtime(true);
            while (hrtime(true) - $start < 61_000_000_000) {
                usleep(100_000);
            }
            $age = (hrtime(true) - $start) / 1e9;
            $stop = hrtime(true);
            $closed = MonotonicProcessDrain::stop($process, $input, $receipt, 2);
            $checks['older_than60_seconds'] = ['age_seconds' => $age, 'drain_seconds' => (hrtime(true) - $stop) / 1e9, 'workers' => $closed['workers'], 'orderly' => $closed['orderly']];
        } else {
            $caught = null;
            try {
                MonotonicProcessDrain::stop($process, $input, $receipt, $kind === 'hang' ? 0.15 : 2);
            } catch (RuntimeException $e) {
                $caught = $e;
            }
            $expected = $kind === 'hang' ? 'Monotonic drain deadline exceeded' : 'Invalid Cloud shutdown receipt';
            if (! $caught || ! str_contains($caught->getMessage(), $expected)) {
                throw new RuntimeException('Expected drain rejection:'.$kind);
            }
            $checks[$kind === 'hang' ? 'monotonic_deadline_exceeded' : 'nonzero_workers_receipt_rejected'] = true;
        }
    } finally {
        // Exclusively the known disposable PHP child, never MariaDB/unknown PIDs.
        if ($process->isRunning()) {
            $process->stop(0.1);
        }
    }
    $socket = @stream_socket_client('tcp://127.0.0.1:'.$port, $errno, $message, 0.2);
    if ($socket) {
        fclose($socket);
        throw new RuntimeException('Disposable listener survived.');
    }
    $checks[$kind.'_listener_closed'] = true;
}
$primary = new RuntimeException('original-primary');
$secondary = new RuntimeException('drain-secondary');
$recorded = false;
try {
    try {
        throw $primary;
    } finally {
        MonotonicProcessDrain::preserving($primary, fn () => throw $secondary, function ($error) use ($secondary, &$recorded) {
            $recorded = $error === $secondary;
        });
    }
} catch (Throwable $e) {
    if ($e !== $primary || ! $recorded) {
        throw new RuntimeException('Primary error replaced.');
    }
}
$checks['original_primary_preserved_and_secondary_recorded'] = true;
try {
    MonotonicProcessDrain::preserving(null, fn () => throw $secondary, fn () => null);
    throw new LogicException('Expected drain error.');
} catch (RuntimeException $e) {
    if ($e !== $secondary) {
        throw $e;
    }
}
$checks['standalone_drain_error_not_suppressed'] = true;
$result = ['passed' => true, 'database_connections' => 0, 'checks' => $checks, 'at' => gmdate(DATE_ATOM)];
file_put_contents($evidence.'/drain-directed-'.$tag.'.json', json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
