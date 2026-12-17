<?php

use App\Domains\Development\IdentitySandbox\ResourceIdentities;
use App\Domains\Development\IdentitySandbox\SandboxGuard;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../backend/vendor/autoload.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
SandboxGuard::check();
// No HTTP route or ordinary Artisan command. Credentials/manifest come only from the guarded evaluator.
if (count($argv) !== 11 || $argv[1] !== 'backfill') {
    throw new LogicException('backfill tenant branch actor installation_uuid dataset_uuid batch_uuid resource after limit');
}
foreach ([2, 3, 4] as $index) {
    if (! ctype_digit($argv[$index]) || (int) $argv[$index] < 1) {
        throw new LogicException('Contexto numerico invalido.');
    }
}
if (! ctype_digit($argv[10])) {
    throw new LogicException('Limite numerico requerido.');
}
$service = app(ResourceIdentities::class);
$installation = $service->installation((int) $argv[2], (int) $argv[3], (int) $argv[4], $argv[5], $argv[6]);
echo json_encode($service->backfill((int) $argv[2], $installation->id, (int) $argv[4], $argv[8], $argv[7], $argv[9], (int) $argv[10]), JSON_THROW_ON_ERROR).PHP_EOL;
