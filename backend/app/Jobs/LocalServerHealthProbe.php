<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use LogicException;

final class LocalServerHealthProbe implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $installation, public string $nonce) {}

    public function handle(): void
    {
        if (! preg_match('/\A[a-f0-9-]{36}\z/', $this->installation) || ! preg_match('/\A[a-f0-9]{32}\z/', $this->nonce)
            || ! hash_equals((string) getenv('NEXORA_LOCAL_INSTALLATION'), $this->installation)) {
            throw new LogicException('Diagnostico ajeno a la instalacion.');
        }
        // Short-lived, installation-prefixed health receipt, never a business operation.
        Cache::put('local-server-health-'.$this->nonce, ['installation' => $this->installation, 'processed_at' => now()->toISOString()], 60);
    }
}
