<?php

namespace App\Domains\Cloud;

use App\Models\CloudUser;

interface CloudOfflineSigningCustody
{
    public function enrollment(array $payload): string;

    public function change(string $action, object $vault, CloudUser $actor, ?string $targetKid): array;

    public function sign(array $claims): array;

    public function publicSet(): array;
}
