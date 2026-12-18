<?php

use Symfony\Component\Process\Process;

// Development CLI only; no application runtime dependency or global changes.
final class NexoraStorageBudget
{
    public static function require(string $path, string $operation, int $bytes, string $mode = 'heavy'): void
    {
        if (PHP_SAPI !== 'cli') {
            throw new LogicException('Storage preflight requires CLI.');
        }
        $process = new Process(['node', dirname(__DIR__).'/nexora-storage-budget.mjs', '--path', $path, '--operation', $operation, '--bytes', (string) $bytes, '--mode', $mode]);
        $process->setTimeout(15)->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput()));
        }
        if ($process->getErrorOutput()) {
            fwrite(STDERR, $process->getErrorOutput());
        }
    }
}
