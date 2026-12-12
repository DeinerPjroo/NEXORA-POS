<?php

use App\Domains\Cloud\CloudAccess;
use App\Models\CloudPlan;
use App\Models\CloudPlanVersion;
use App\Models\CloudSubscription;
use App\Models\CloudSubscriptionEvent;
use App\Models\CloudUser;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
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
    $data = Validator::make($input, ['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'ends_with:@example.test'], 'password' => ['required', 'string', 'min:20', 'max:72'], 'role' => ['required', Rule::in(CloudAccess::ROLES)], 'expired_subscription_for_company_id' => ['sometimes', 'integer', 'min:1']])->validate();
    $company = $data['expired_subscription_for_company_id'] ?? null;
    unset($data['expired_subscription_for_company_id']);
    $user = DB::transaction(function () use ($data, $company) {
        $user = CloudUser::create([...$data, 'is_active' => true]);
        if ($company) {
            $tenant = Tenant::findOrFail($company);
            if (! User::where('tenant_id', $tenant->id)->where('email', 'like', '%@example.test')->exists() || CloudSubscription::where('tenant_id', $tenant->id)->exists()) {
                throw new LogicException('Solo empresa ficticia sin suscripcion.');
            }
            $plan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $user->id]);
            $terms = ['name' => 'Plan gracia fixture', 'description' => null, 'state' => 'active', 'visible' => false, 'currency' => 'COP', 'monthly_price' => '10.00', 'annual_price' => null, 'trial_days' => 0, 'branch_limit' => 1, 'employee_limit' => 10, 'terminal_limit' => 1, 'modules' => ['pos'], 'features' => [], 'support_level' => null, 'display_order' => 0];
            $version = CloudPlanVersion::create(['cloud_plan_id' => $plan->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => $terms, 'reason' => 'Fixture E2E', 'created_by' => $user->id, 'created_at' => now()]);
            $root = CloudSubscription::create(['tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(), 'created_by' => $user->id, 'created_at' => now()]);
            CloudSubscriptionEvent::create(['tenant_id' => $tenant->id, 'cloud_subscription_id' => $root->id, 'cloud_plan_id' => $plan->id, 'cloud_plan_version_id' => $version->id, 'revision' => 1, 'schema_version' => 1, 'kind' => 'assigned', 'cycle' => 'monthly', 'company_name' => $tenant->name, 'currency' => 'COP', 'amount' => '10.00', 'timezone' => $tenant->timezone, 'starts_at' => '2020-01-01 00:00:00', 'ends_at' => '2020-02-01 00:00:00', 'conditions' => $terms, 'reason' => 'Fixture E2E vencido, no historial real', 'created_by' => $user->id, 'created_at' => now()]);
        }

        return $user;
    });
    echo json_encode(['id' => $user->id]);
} catch (Throwable $error) {
    fwrite(STDERR, 'No se pudo preparar la cuenta Cloud ficticia.');
    exit(1);
}
