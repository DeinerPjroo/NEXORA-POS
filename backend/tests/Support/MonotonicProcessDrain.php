<?php

namespace Tests\Support;

use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Throwable;

final class MonotonicProcessDrain
{
    public static function cleanup(?Throwable $primary, array $actions, callable $record): void
    {
        $first = null;
        foreach ($actions as $name => $action) {
            try {
                $action();
            } catch (Throwable $error) {
                $first ??= $error;
                try {
                    $record($name, $error);
                } catch (Throwable) {
                }
            }
        }
        if (! $primary && $first) {
            throw $first;
        }
    }

    public static function stop(Process $process, InputStream $input, string $receipt, float $seconds = 60): array
    {
        if ($seconds <= 0) {
            throw new RuntimeException('Invalid drain deadline.');
        }
        // Symfony's Windows PID may identify the command wrapper. Bind the
        // receipt to the child identity received on its owned stdout pipe.
        $ready = json_decode(strtok(trim($process->getOutput()), "\n"), true, 16, JSON_THROW_ON_ERROR);
        $pid = $ready['pid'] ?? null;
        if (! is_int($pid) || $pid < 1) {
            throw new RuntimeException('Missing owned child readiness identity.');
        }
        $deadline = hrtime(true) + (int) ($seconds * 1_000_000_000);
        $process->setTimeout(null);
        $input->write("stop\n");
        $input->close();
        while ($process->isRunning()) {
            if (hrtime(true) >= $deadline) {
                throw new RuntimeException('Monotonic drain deadline exceeded; process ownership retained.');
            }
            usleep(10_000);
        }
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Cloud HTTP did not exit successfully.');
        }
        $closed = json_decode(file_get_contents($receipt), true, 16, JSON_THROW_ON_ERROR);
        if (($closed['pid'] ?? null) !== $pid || ($closed['orderly'] ?? false) !== true || ($closed['workers'] ?? null) !== 0) {
            throw new RuntimeException('Invalid Cloud shutdown receipt.');
        }

        return $closed;
    }

    public static function preserving(?Throwable $primary, callable $drain, callable $record): void
    {
        try {
            $drain();
        } catch (Throwable $secondary) {
            if (! $primary) {
                throw $secondary;
            }
            try {
                $record($secondary);
            } catch (Throwable) {
                // Evidence failure must not replace the original integration error.
            }
        }
    }
}
