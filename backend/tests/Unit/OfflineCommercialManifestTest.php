<?php

namespace Tests\Unit;

use App\Domains\Cloud\CloudOfflineSnapshot;
use App\Domains\Cloud\OfflineManifestSigner;
use App\Domains\Identity\OfflineCanonicalJson;
use App\Domains\Identity\OfflineCommercialPolicy;
use App\Domains\Identity\OfflineLicenseClaims;
use App\Domains\Identity\OfflineManifestVerifier;
use App\Domains\Identity\OfflineRevisionGate;
use PHPUnit\Framework\TestCase;

final class OfflineCommercialManifestTest extends TestCase
{
    protected function setUp(): void
    {
        if (! extension_loaded('sodium')) {
            $this->markTestSkipped('Run this targeted test with PHP -d extension=sodium.');
        }
    }

    public static function claims(): array
    {
        $limits = $budgets = [];
        foreach (OfflineLicenseClaims::limitKinds() as $kind) {
            $limit = match ($kind) {
                'branch' => 1, 'employee' => 5, 'terminal', 'device' => 2, default => null
            };
            $limits[$kind] = ['configured' => $limit !== null, 'unlimited' => false, 'limit' => $limit];
            $budgets[$kind] = $limit ?? 0;
        }

        return ['schema_version' => 1, 'license_uuid' => '10000000-0000-4000-8000-000000000001', 'tenant_uuid' => '20000000-0000-4000-8000-000000000001', 'branch_uuid' => '30000000-0000-4000-8000-000000000001', 'installation_uuid' => '40000000-0000-4000-8000-000000000001', 'contract_uuid' => '50000000-0000-4000-8000-000000000001', 'deployment' => 'local_cloud', 'entitlement_kind' => 'subscription', 'plan' => ['id' => 1, 'version_id' => 2, 'name' => 'SIMULADO pruebas, no oferta comercial'], 'revision' => 1, 'commercial_revision' => 3, 'status' => 'active', 'issued_at' => 1700000000, 'not_before' => 1700000000, 'expires_at' => 1700604800, 'offline_deadline' => 1700086400, 'offline_window_seconds' => 86400, 'modules' => ['cash', 'dining', 'employees', 'pos'], 'payment_capabilities' => [], 'limits' => $limits, 'budgets' => $budgets, 'renewal' => ['mode' => 'explicit_revision', 'retry_extends' => false], 'revocation' => ['visibility' => 'on_receipt', 'immediate_offline' => false]];
    }

    private function material(array $claims): array
    {
        $pair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($pair);
        $public = sodium_crypto_sign_publickey($pair);
        $jws = OfflineManifestSigner::sign($claims, 'synthetic-key-1', $secret);

        return [$jws, $public, $secret];
    }

    private function binding(array $c): array
    {
        return array_intersect_key($c, array_flip(['license_uuid', 'tenant_uuid', 'branch_uuid', 'installation_uuid']));
    }

    private function rejected(callable $fn): void
    {
        try {
            $fn();
            self::fail('Expected rejection.');
        } catch (\InvalidArgumentException|\DomainException|\JsonException $e) {
            self::assertNotSame('', $e->getMessage());
        }
    }

    public function test_real_signature_and_closed_canonical_profile(): void
    {
        $c = self::claims();
        [$jws, $public, $secret] = $this->material($c);
        $verified = OfflineManifestVerifier::verify($jws, ['synthetic-key-1' => $public]);
        self::assertEquals($c, $verified->claims);
        self::assertSame(hash('sha256', $jws), $verified->digest);
        self::assertTrue(strpos($jws, base64_encode($secret)) === false);
        self::assertSame(OfflineCanonicalJson::encode($c), OfflineCanonicalJson::encode(array_reverse($c, true)));
        foreach (['{"a":1,"a":1}', '{"a":1.0}', '{ "a":1}', '{"a":1e0}', '{"a":9007199254740992}'] as $bad) {
            $this->rejected(fn () => OfflineCanonicalJson::decode($bad));
        }
        $parts = explode('.', $jws);
        $parts[1] = OfflineManifestVerifier::encode64(OfflineCanonicalJson::encode([...$c, 'revision' => 2]));
        $this->rejected(fn () => OfflineManifestVerifier::verify(implode('.', $parts), ['synthetic-key-1' => $public]));
        $this->rejected(fn () => OfflineManifestVerifier::verify($jws, ['untrusted-id' => $public]));
        $this->rejected(fn () => OfflineManifestVerifier::verify($jws, ['synthetic-key-1' => $secret]));
        $parts = explode('.', $jws);
        $parts[0] = OfflineManifestVerifier::encode64(OfflineCanonicalJson::encode(['alg' => 'none', 'kid' => 'synthetic-key-1', 'typ' => OfflineManifestVerifier::TYPE]));
        $this->rejected(fn () => OfflineManifestVerifier::verify(implode('.', $parts), ['synthetic-key-1' => $public]));
    }

    public function test_identity_expiry_clock_and_capacity_are_independent_of_signature(): void
    {
        $c = self::claims();
        [$jws, $public] = $this->material($c);
        $v = OfflineManifestVerifier::verify($jws, ['synthetic-key-1' => $public]);
        $b = $this->binding($c);
        self::assertSame('active', OfflineCommercialPolicy::state($v, $b, $c['issued_at'], true)['status']);
        self::assertSame('quarantined', OfflineCommercialPolicy::state($v, $b, $c['issued_at'], false)['status']);
        self::assertSame('scheduled', OfflineCommercialPolicy::state($v, $b, $c['issued_at'] - 1, true)['status']);
        [$futureJws, $futurePublic] = $this->material([...$c, 'issued_at' => $c['issued_at'] + 60]);
        $future = OfflineManifestVerifier::verify($futureJws, ['synthetic-key-1' => $futurePublic]);
        self::assertSame('scheduled', OfflineCommercialPolicy::state($future, $b, $c['issued_at'], true)['status']);
        self::assertSame('offline_expired', OfflineCommercialPolicy::state($v, $b, $c['offline_deadline'], true)['status']);
        self::assertSame('expired', OfflineCommercialPolicy::state($v, $b, $c['expires_at'], true)['status']);
        self::assertTrue(OfflineCommercialPolicy::state($v, $b, $c['expires_at'], true)['existing_operations_preserved']);
        $this->rejected(fn () => OfflineCommercialPolicy::state($v, [...$b, 'installation_uuid' => $c['tenant_uuid']], $c['issued_at'], true));
        $this->rejected(fn () => OfflineCommercialPolicy::state($v, [...$b, 'tenant_uuid' => $c['installation_uuid']], $c['issued_at'], true));
        OfflineCommercialPolicy::assertCapacity($v, $b, $c['issued_at'], true, 'employee', 4);
        self::assertTrue(true);
        $this->rejected(fn () => OfflineCommercialPolicy::assertCapacity($v, $b, $c['issued_at'], true, 'employee', 5));
        $this->rejected(fn () => OfflineCommercialPolicy::assertCapacity($v, $b, $c['issued_at'], true, 'payment_capture_device', 0));
        $this->rejected(fn () => OfflineCommercialPolicy::assertModules($v, $b, $c['issued_at'], true, ['deliveries']));
        $this->rejected(fn () => OfflineCommercialPolicy::assertModules($v, $b, $c['expires_at'], true, ['pos']));
    }

    public function test_replay_renewal_revocation_and_key_rotation_do_not_roll_back(): void
    {
        $c = self::claims();
        [$jws, $public, $secret] = $this->material($c);
        $v = OfflineManifestVerifier::verify($jws, ['synthetic-key-1' => $public]);
        $b = $this->binding($c);
        $first = OfflineRevisionGate::compare($v, $b, null);
        $old = array_diff_key($first, ['changed' => true]);
        self::assertTrue($first['changed']);
        self::assertFalse(OfflineRevisionGate::compare($v, $b, $old)['changed']);
        self::assertSame($c['offline_deadline'], $v->claims['offline_deadline']);
        $mutated = OfflineManifestVerifier::verify(OfflineManifestSigner::sign([...$c, 'plan' => [...$c['plan'], 'name' => 'Changed']], 'synthetic-key-1', $secret), ['synthetic-key-1' => $public]);
        $this->rejected(fn () => OfflineRevisionGate::compare($mutated, $b, $old));
        $newPair = sodium_crypto_sign_keypair();
        $newPublic = sodium_crypto_sign_publickey($newPair);
        $renewed = [...$c, 'revision' => 2, 'issued_at' => $c['issued_at'] + 3600, 'offline_deadline' => $c['offline_deadline'] + 3600];
        $newJws = OfflineManifestSigner::sign($renewed, 'synthetic-key-2', sodium_crypto_sign_secretkey($newPair));
        $this->rejected(fn () => OfflineManifestVerifier::verify($newJws, ['synthetic-key-1' => $public]));
        $new = OfflineManifestVerifier::verify($newJws, ['synthetic-key-1' => $public, 'synthetic-key-2' => $newPublic]);
        $next = OfflineRevisionGate::compare($new, $b, $old);
        self::assertTrue($next['changed']);
        $this->rejected(fn () => OfflineRevisionGate::compare($v, $b, array_diff_key($next, ['changed' => true])));
        $this->rejected(fn () => OfflineManifestVerifier::verify($jws, ['synthetic-key-2' => $newPublic]));
        $revoked = OfflineManifestVerifier::verify(OfflineManifestSigner::sign([...$renewed, 'revision' => 3, 'status' => 'revoked'], 'synthetic-key-2', sodium_crypto_sign_secretkey($newPair)), ['synthetic-key-2' => $newPublic]);
        self::assertSame('revoked', OfflineCommercialPolicy::state($revoked, $b, $c['issued_at'] + 3600, true)['status']);
    }

    public function test_permanent_is_prepared_but_not_commercially_enabled(): void
    {
        $c = [...self::claims(), 'deployment' => 'local_permanent', 'entitlement_kind' => 'permanent', 'expires_at' => null];
        [$jws, $public] = $this->material($c);
        $v = OfflineManifestVerifier::verify($jws, ['synthetic-key-1' => $public]);
        self::assertSame('permanent_not_enabled', OfflineCommercialPolicy::state($v, $this->binding($c), $c['issued_at'], true)['status']);
        $this->rejected(fn () => OfflineLicenseClaims::validate([...$c, 'entitlement_kind' => 'subscription']));
        $this->rejected(fn () => OfflineLicenseClaims::validate([...self::claims(), 'offline_window_seconds' => 3600]));
        $this->rejected(fn () => OfflineLicenseClaims::validate([...self::claims(), 'unknown_field' => true]));
        $this->rejected(fn () => OfflineLicenseClaims::validate([...self::claims(), 'modules' => ['pos']]));
    }

    public function test_cloud_projection_reuses_current_rights_and_requires_explicit_policy(): void
    {
        $c = self::claims();
        $license = ['mode' => 'subscription', 'company_status' => 'active', 'commercial_access_state' => 'enabled', 'coverage_state' => 'active', 'contract_id' => $c['contract_uuid'], 'revision' => 7, 'source' => ['ends_at' => gmdate(DATE_ATOM, $c['expires_at'])], 'terms' => ['plan_id' => 1, 'plan_version_id' => 2, 'plan_name' => 'SIMULADO vigente', 'modules' => array_map(fn ($code) => ['code' => $code, 'available_in_application' => true], $c['modules']), 'limits' => $c['limits'], 'payment_capabilities' => []]];
        $policy = ['deployment' => 'local_cloud', 'window_seconds' => 86400, 'device_limit' => 2, 'budgets' => $c['budgets']];
        $out = CloudOfflineSnapshot::fromLicense($license, $this->binding($c), 1, $c['issued_at'], $policy);
        self::assertSame($c['modules'], $out['modules']);
        self::assertSame(7, $out['commercial_revision']);
        self::assertSame($c['expires_at'], $out['expires_at']);
        $this->rejected(fn () => CloudOfflineSnapshot::fromLicense([...$license, 'mode' => 'legacy'], $this->binding($c), 1, $c['issued_at'], $policy));
        $this->rejected(fn () => CloudOfflineSnapshot::fromLicense([...$license, 'coverage_state' => 'expired'], $this->binding($c), 1, $c['issued_at'], $policy));
        $this->rejected(fn () => CloudOfflineSnapshot::fromLicense($license, $this->binding($c), 1, $c['issued_at'], [...$policy, 'deployment' => 'local_permanent']));
        $this->rejected(fn () => CloudOfflineSnapshot::fromLicense($license, $this->binding($c), 1, $c['issued_at'], [...$policy, 'window_seconds' => null]));
        foreach (OfflineLicenseClaims::WINDOWS as $window) {
            $out = CloudOfflineSnapshot::fromLicense($license, $this->binding($c), 1, $c['issued_at'], [...$policy, 'window_seconds' => $window]);
            self::assertSame($window, $out['offline_window_seconds']);
            self::assertSame(min($c['expires_at'], $c['issued_at'] + $window), $out['offline_deadline']);
        }
    }
}
