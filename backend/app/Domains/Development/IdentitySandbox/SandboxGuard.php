<?php

namespace App\Domains\Development\IdentitySandbox;

use Illuminate\Support\Facades\DB;
use LogicException;

final class SandboxGuard
{
    public static function check(): void
    {
        if (PHP_SAPI !== 'cli' || ! app()->environment('testing') || app()->configurationIsCached() || getenv('NEXORA_IDENTITY_SANDBOX') !== '6-A3') {
            throw new LogicException('Identidades6-A3 solo en sandbox CLI autorizado.');
        }
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        if (! \NexoraEvaluationDatabaseIdentity::enabled()) {
            throw new LogicException('Exige laboratorio3322.');
        }
        \NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
    }
}
