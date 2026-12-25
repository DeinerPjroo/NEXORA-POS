<?php

namespace App\Domains\Identity;

final readonly class VerifiedOfflineManifest
{
    public function __construct(public array $claims, public string $keyId, public string $digest) {}
}
