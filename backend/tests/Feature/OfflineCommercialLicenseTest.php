<?php

namespace Tests\Feature;

use App\Domains\Cloud\OfflineManifestSigner;
use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\OfflineLicenseLedger;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;
use Tests\Unit\OfflineCommercialManifestTest;

final class OfflineCommercialLicenseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') !== '6-B4') {
            $this->markTestSkipped('Registered3322 commercial evaluator only.');
        }
    }

    private function fixture(): array
    {
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO comercial6-B4', 'business_type' => 'restaurant', 'branch_name' => 'Lab', 'name' => 'Propietario ficticio', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-Commercial-923!']);
        $branch = (int) DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $binding = ['license_uuid' => (string) Str::uuid(), 'tenant_uuid' => $owner->tenant->public_id, 'branch_uuid' => (string) Str::uuid(), 'installation_uuid' => (string) Str::uuid()];
        config(['local_server.identity_experiment' => true, 'local_server.network' => true, 'local_server.installation' => $binding['installation_uuid'], 'local_server.boot_uuid' => (string) Str::uuid(), 'local_server.tenant' => $owner->tenant_id, 'local_server.branch' => $branch]);
        app(TenantContext::class)->run($owner->tenant_id, fn () => app(LocalIdentity::class)->anchor($owner));
        $key = sodium_crypto_sign_keypair();
        $key2 = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($key);
        $public2 = sodium_crypto_sign_publickey($key2);
        $ledger = new OfflineLicenseLedger(['fixture-key1' => $public, 'fixture-key2' => $public2]);
        $ledger->register($owner, $binding);
        $now = now()->timestamp;
        $claims = [...OfflineCommercialManifestTest::claims(), ...$binding, 'issued_at' => $now - 3600, 'not_before' => $now - 3600, 'expires_at' => $now + 604800, 'offline_deadline' => $now - 3600 + 86400];

        return [$owner, $ledger, $claims, sodium_crypto_sign_secretkey($key), sodium_crypto_sign_secretkey($key2), $public2];
    }

    private function rejects(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected commercial rejection.');
        } catch (DomainException|\InvalidArgumentException|HttpExceptionInterface $e) {
            $this->assertTrue(true);
        }
    }

    public function test_receipts_renewal_rotation_and_tenant_scope_do_not_duplicate_or_extend(): void
    {
        [$owner, $ledger, $c, $key, $key2, $pub2] = $this->fixture();
        $compact = OfflineManifestSigner::sign($c, 'fixture-key1', $key);
        $op = (string) Str::uuid();
        $result = $ledger->receive($owner, $compact, $op);
        $this->assertSame($result, $ledger->receive($owner, $compact, $op));
        $this->assertSame($result, $ledger->receive($owner, $compact, (string) Str::uuid()));
        $this->assertSame(1, DB::table('offline_commercial_receipts')->where('installation_uuid', $c['installation_uuid'])->count());
        $this->assertSame($c['offline_deadline'], $result['offline_deadline']);
        $this->assertTrue($ledger->current($owner)['can_start']);
        $renewal = [...$c, 'revision' => 2, 'issued_at' => now()->timestamp, 'offline_deadline' => now()->timestamp + 86400];
        $next = OfflineManifestSigner::sign($renewal, 'fixture-key2', $key2);
        $ledger->receive($owner, $next, (string) Str::uuid());
        $this->assertSame(2, $ledger->current($owner)['revision']);
        $this->rejects(fn () => $ledger->receive($owner, $compact, (string) Str::uuid()));
        $this->assertSame($result, $ledger->receive($owner, $compact, $op));
        $this->assertSame(2, $ledger->current($owner)['revision']);
        $this->rejects(fn () => $ledger->receive($owner, $next, $op));
        $this->rejects(fn () => $ledger->receive($owner, OfflineManifestSigner::sign([...$renewal, 'revision' => 3, 'tenant_uuid' => (string) Str::uuid()], 'fixture-key2', $key2), (string) Str::uuid()));
        $this->rejects(fn () => $ledger->receive($owner, OfflineManifestSigner::sign([...$renewal, 'revision' => 3, 'commercial_revision' => 1], 'fixture-key2', $key2), (string) Str::uuid()));
        $rotated = new OfflineLicenseLedger(['fixture-key2' => $pub2]);
        $this->assertSame(2, $rotated->current($owner)['revision']);
        $this->rejects(fn () => $rotated->receive($owner, $compact, (string) Str::uuid()));
        $other = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO otra empresa', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro propietario', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-Other-923!']);
        $this->rejects(fn () => $ledger->current($other));
        $this->assertSame(0, DB::table('sales')->count());
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_filesystem_high_water_blocks_sql_rollback_until_exact_retry(): void
    {
        [$owner, $ledger, $c, $key] = $this->fixture();
        $ledger->receive($owner, OfflineManifestSigner::sign($c, 'fixture-key1', $key), (string) Str::uuid());
        $new = OfflineManifestSigner::sign([...$c, 'revision' => 2], 'fixture-key1', $key);
        $op = (string) Str::uuid();
        DB::beginTransaction();
        try {
            $ledger->receive($owner, $new, $op);
        } finally {
            DB::rollBack();
        }
        $this->assertSame(1, DB::table('offline_commercial_bindings')->where('installation_uuid', $c['installation_uuid'])->value('revision'));
        $this->assertFalse($ledger->current($owner)['can_start']);
        $this->rejects(fn () => $ledger->receive($owner, OfflineManifestSigner::sign($c, 'fixture-key1', $key), (string) Str::uuid()));
        $result = $ledger->receive($owner, $new, $op);
        $this->assertSame(2, $result['revision']);
        $this->assertSame($result, $ledger->receive($owner, $new, $op));
        $this->assertTrue($ledger->current($owner)['can_start']);
        $this->assertSame(2, DB::table('offline_commercial_receipts')->where('installation_uuid', $c['installation_uuid'])->count());
    }

    public function test_expiry_revocation_capacity_and_clock_quarantine_preserve_state(): void
    {
        [$owner, $ledger, $c, $key] = $this->fixture();
        $now = now()->timestamp;
        $expired = [...$c, 'issued_at' => $now - 172800, 'not_before' => $now - 172800, 'expires_at' => $now - 86400, 'offline_deadline' => $now - 86400];
        $ledger->receive($owner, OfflineManifestSigner::sign($expired, 'fixture-key1', $key), (string) Str::uuid());
        $this->assertSame('expired', $ledger->current($owner)['status']);
        $this->assertTrue($ledger->current($owner)['existing_operations_preserved']);
        $active = [...$c, 'revision' => 2];
        $signed = OfflineManifestSigner::sign($active, 'fixture-key1', $key);
        $ledger->receive($owner, $signed, (string) Str::uuid());
        $this->assertSame('active', $ledger->current($owner)['status']);
        $revoked = OfflineManifestSigner::sign([...$c, 'revision' => 3, 'status' => 'revoked'], 'fixture-key1', $key);
        $ledger->receive($owner, $revoked, (string) Str::uuid());
        $this->assertSame('revoked', $ledger->current($owner)['status']);
        $this->rejects(fn () => $ledger->receive($owner, $signed, (string) Str::uuid()));
        // Simulated changed boot in this SQL fixture, never the Windows clock.
        config(['local_server.boot_uuid' => (string) Str::uuid()]);
        $this->assertSame('quarantined', $ledger->current($owner)['status']);
        $this->assertSame(1, DB::table('local_identity_clocks')->where('installation_uuid', $c['installation_uuid'])->value('quarantined'));
        $this->assertSame(3, DB::table('offline_commercial_bindings')->where('installation_uuid', $c['installation_uuid'])->value('revision'));
        $this->assertSame(0, DB::table('sales')->count());
        $this->assertSame(0, DB::table('payments')->count());
    }
}
