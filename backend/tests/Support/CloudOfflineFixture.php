<?php

namespace Tests\Support;

use App\Domains\Cloud\CloudOfflineAdministration;
use App\Domains\Identity\OfflineLicenseClaims;
use App\Domains\Identity\OfflineManifestVerifier;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Identity\Totp;
use App\Models\CloudPlan;
use App\Models\CloudPlanVersion;
use App\Models\CloudSubscription;
use App\Models\CloudSubscriptionEvent;
use App\Models\CloudUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait CloudOfflineFixture
{
    private function cloudFixture(bool $unlimited = false, ?int $laboratorySeconds = null): array
    {
        config(['offline_commercial.custody_provider' => 'experimental_encrypted_db', 'local_server.identity_experiment' => false]);
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO Cloud offline', 'business_type' => 'restaurant', 'branch_name' => 'Lab', 'name' => 'Propietario ficticio', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-Restaurant-923!']);
        $codes = array_map(fn () => strtoupper(bin2hex(random_bytes(16))), range(1, 8));
        $actor = CloudUser::create(['name' => 'Cloud ficticio', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-Cloud-923!', 'role' => 'owner', 'is_active' => true, 'auth_version' => 1, 'mfa_revision' => 1, 'mfa_enabled_at' => now(), 'mfa_secret' => app(Totp::class)->secret(), 'mfa_recovery_hashes' => array_map(fn ($c) => hash('sha256', $c), $codes)]);
        $plan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $actor->id]);
        $conditions = ['name' => 'SIMULADO no oferta comercial', 'state' => 'active', 'visible' => false, 'currency' => 'COP', 'monthly_price' => '0.00', 'annual_price' => null, 'trial_days' => 0, 'branch_limit' => 2, 'branch_unlimited' => false, 'employee_limit' => $unlimited ? null : 3, 'employee_unlimited' => $unlimited, 'terminal_limit' => 2, 'terminal_unlimited' => false, 'modules' => ['pos', 'cash', 'employees', 'multi_branch']];
        if ($laboratorySeconds !== null) {
            abort_unless(getenv('NEXORA_B4_INTEGRATED') === '6-B4' && in_array($laboratorySeconds, [300, 600], true), 403);
            $conditions['modules'][] = 'kitchen';
            $conditions['modules'][] = 'pickup';
        }
        $version = CloudPlanVersion::create(['cloud_plan_id' => $plan->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => $conditions, 'reason' => 'Fixture explícito', 'created_by' => $actor->id, 'created_at' => now()]);
        $subscription = CloudSubscription::create(['tenant_id' => $owner->tenant_id, 'public_id' => (string) Str::uuid(), 'created_by' => $actor->id, 'created_at' => now()]);
        CloudSubscriptionEvent::create(['tenant_id' => $owner->tenant_id, 'cloud_subscription_id' => $subscription->id, 'cloud_plan_id' => $plan->id, 'cloud_plan_version_id' => $version->id, 'revision' => 1, 'schema_version' => 1, 'kind' => 'assigned', 'cycle' => 'monthly', 'company_name' => 'SIMULADO Cloud offline', 'currency' => 'COP', 'amount' => '0.00', 'timezone' => 'America/Bogota', 'starts_at' => now()->subDay(), 'ends_at' => $laboratorySeconds === null ? now()->addDays(45) : now()->addSeconds($laboratorySeconds), 'conditions' => $conditions, 'reason' => 'Fixture', 'created_by' => $actor->id, 'created_at' => now()]);
        $r = Request::create('/api/v1/cloud/offline', 'POST');
        $r->setLaravelSession(app('session')->driver('array'));
        $r->session()->start();
        $r->session()->put('cloud.auth_version', 1);
        $r->session()->put('cloud.mfa_verified', 1);
        Auth::guard('cloud')->setUser($actor);

        return [$owner, $actor, $r, app(CloudOfflineAdministration::class), $codes, (int) DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id')];
    }

    private function command(array $fields): array
    {
        return ['operation_id' => (string) Str::uuid(), 'reason' => 'SIMULADO validación explícita', 'confirmed' => true, ...$fields];
    }

    private function factor(string $code): array
    {
        return ['current_password' => 'Synthetic-Cloud-923!', 'method' => 'recovery', 'credential' => $code];
    }

    private function budgets(int $employees): array
    {
        return [...array_fill_keys(OfflineLicenseClaims::limitKinds(), 0), 'branch' => 1, 'employee' => $employees, 'terminal' => 1, 'device' => 1];
    }

    private function registerInstallation($admin, $r, int $tenant, int $branch, string $branchUuid): array
    {
        $pair = sodium_crypto_sign_keypair();
        $id = (string) Str::uuid();
        $result = $admin->execute($r, 'installation.register', $tenant, $this->command(['installation_uuid' => $id, 'branch_id' => $branch, 'branch_uuid' => $branchUuid, 'receipt_public' => OfflineManifestVerifier::encode64(sodium_crypto_sign_publickey($pair))]));

        return [$result, sodium_crypto_sign_secretkey($pair)];
    }
}
