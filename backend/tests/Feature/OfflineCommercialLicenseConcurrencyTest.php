<?php

namespace Tests\Feature;

use App\Domains\Cloud\OfflineManifestSigner;
use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\OfflineLicenseLedger;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;
use Tests\Unit\OfflineCommercialManifestTest;

final class OfflineCommercialLicenseConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_replayed_signed_revision_is_applied_once(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO licencia concurrente', 'business_type' => 'restaurant', 'branch_name' => 'Lab', 'name' => 'Owner ficticio', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-B4-Race-923!']);
        $binding = ['installation_uuid' => (string) Str::uuid(), 'license_uuid' => (string) Str::uuid(), 'branch_uuid' => (string) Str::uuid(), 'tenant_uuid' => $owner->tenant->public_id];
        $settings = ['local_server.identity_experiment' => true, 'local_server.network' => true, 'local_server.installation' => $binding['installation_uuid'], 'local_server.boot_uuid' => (string) Str::uuid(), 'local_server.tenant' => $owner->tenant_id, 'local_server.branch' => (int) DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id')];
        config($settings);
        app(TenantContext::class)->run($owner->tenant_id, fn () => app(LocalIdentity::class)->anchor($owner));
        $key = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($key);
        (new OfflineLicenseLedger(['race-key' => $public]))->register($owner, $binding);
        $now = now()->timestamp;
        $claims = [...OfflineCommercialManifestTest::claims(), ...$binding, 'issued_at' => $now - 3600, 'not_before' => $now - 3600, 'expires_at' => $now + 86400, 'offline_deadline' => $now - 3600 + 86400];
        $manifest = OfflineManifestSigner::sign($claims, 'race-key', sodium_crypto_sign_secretkey($key));
        $input = ['operation' => 'local.commercial.receive', 'actor_id' => $owner->id, 'settings' => $settings, 'manifest' => $manifest, 'public_keys' => ['race-key' => base64_encode($public)], 'operation_uuid' => (string) Str::uuid()];
        $results = $this->race([$input, $input]);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $this->assertSame($results[0]['receipt'], $results[1]['receipt']);
        $this->assertSame(1, DB::table('offline_commercial_receipts')->count());
        $this->assertSame(1, DB::table('offline_commercial_bindings')->value('revision'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'local.commercial_manifest_received')->count());
        $this->assertSame(1, count(glob(\NexoraEvaluationDatabaseIdentity::ROOT.'/runs/'.DB::getDatabaseName().'.commercial/'.$binding['installation_uuid'].'/*.jws')));
        $this->assertSame(0, DB::table('sales')->count());
        $this->assertSame(0, DB::table('payments')->count());
    }
}
