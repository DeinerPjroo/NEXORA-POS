<?php

use App\Domains\Cloud\CloudAccess;
use App\Models\CloudUser;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

// Solo prepara datos ficticios en la base dedicada; no publica un endpoint ni cambia límites.
if (PHP_SAPI !== 'cli' || getenv('NEXORA_E2E_FIXTURE') !== '1') {
    fwrite(STDERR, "Este script exige el contexto explícito de fixtures E2E.\n");
    exit(1);
}
$backend = realpath(__DIR__.'/../backend');
$expected = realpath($backend.'/database/e2e.sqlite');
$actual = realpath((string) getenv('DB_DATABASE'));
if (! $expected || ! $actual || strcasecmp(dirname($expected), (string) realpath($backend.'/database')) !== 0 || basename($expected) !== 'e2e.sqlite' || strcasecmp($expected, $actual) !== 0 || getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_URL')) {
    fwrite(STDERR, "Fixture rechazado: solo se permite backend/database/e2e.sqlite con driver SQLite.\n");
    exit(1);
}
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
if ($app->configurationIsCached()) {
    fwrite(STDERR, "Fixture rechazado: no se permite configuración en caché.\n");
    exit(1);
}
$app->make(Kernel::class)->bootstrap();
if ($app->configurationIsCached() || config('database.default') !== 'sqlite' || strcasecmp((string) realpath(config('database.connections.sqlite.database')), $expected) !== 0 || config('database.connections.sqlite.url')) {
    fwrite(STDERR, "Fixture rechazado: la configuración efectiva no es la base aislada esperada.\n");
    exit(1);
}
try {
    $input = json_decode(stream_get_contents(STDIN, 4096), true, 512, JSON_THROW_ON_ERROR);
    $data = Validator::make($input, ['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'ends_with:@example.test'], 'password' => ['required', 'string', 'min:20', 'max:72'], 'role' => ['required', Rule::in(CloudAccess::ROLES)]])->validate();
    $user = CloudUser::create([...$data, 'is_active' => true]);
    echo json_encode(['id' => $user->id]);
} catch (Throwable $error) {
    fwrite(STDERR, 'No se pudo preparar la cuenta Cloud ficticia.');
    exit(1);
}
