<?php

namespace Tests\Feature;

use App\Domains\Identity\OfflineManifestVerifier;
use App\Domains\Identity\OfflinePublicKeySet;
use App\Domains\Identity\OfflineSignedControl;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\CloudOfflineFixture;
use Tests\TestCase;

final class CloudOfflineEnrollmentTest extends TestCase
{
    use CloudOfflineFixture,DatabaseTransactions;

    public function test_enrollment_is_mfa_bound_temporary_single_use_and_proves_local_key_possession(): void
    {
        [$owner,$actor,$r,$admin,$codes,$branch] = $this->cloudFixture();
        $admin->execute($r, 'key.bootstrap', null, $this->command(['revision' => 0, 'target_kid' => null, ...$this->factor($codes[0])]));
        [$i,$secret] = $this->registerInstallation($admin, $r, $owner->tenant_id, $branch, (string) Str::uuid());
        $d = $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, ...$this->factor($codes[1])]);
        $a = $admin->execute($r, 'enrollment.prepare', $owner->tenant_id, $d);
        $this->assertSame($a, $admin->execute($r, 'enrollment.prepare', $owner->tenant_id, $d));
        $keys = OfflinePublicKeySet::verify($a['public_set']['bundle'], $a['public_set']['root_kid'], OfflineManifestVerifier::decode64($a['public_set']['root_public']));
        $payload = OfflineSignedControl::verify($a['authorization'], OfflineSignedControl::ENROLLMENT, $keys['public_keys']);
        $this->assertSame(300, $payload['expires_at'] - $payload['issued_at']);
        $proof = OfflineSignedControl::sign(['schema_version' => 1, 'installation_uuid' => $i['installation_uuid'], 'operation_uuid' => $d['operation_id'], 'authorization_digest' => hash('sha256', $a['authorization'])], OfflineSignedControl::PROOF, $i['installation_uuid'], $secret);
        $confirm = $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'enrollment_uuid' => $d['operation_id'], 'proof' => $proof]);
        $bad = [...$confirm, 'proof' => substr($proof, 0, -5).'AAAAA'];
        $this->reject(fn () => $admin->execute($r, 'enrollment.confirm', $owner->tenant_id, $bad), 422);
        $accepted = $admin->execute($r, 'enrollment.confirm', $owner->tenant_id, $confirm);
        $this->assertTrue($accepted['confirmed']);
        $this->assertSame($accepted, $admin->execute($r, 'enrollment.confirm', $owner->tenant_id, $confirm));
        $this->reject(fn () => $admin->execute($r, 'enrollment.confirm', $owner->tenant_id, [...$confirm, 'operation_id' => (string) Str::uuid()]), 409);
        $this->reject(fn () => $admin->execute($r, 'enrollment.prepare', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, ...$this->factor($codes[2])])), 409);
        [$second,$secondSecret] = $this->registerInstallation($admin, $r, $owner->tenant_id, $branch, DB::table('cloud_offline_installations')->where('installation_uuid', $i['installation_uuid'])->value('branch_uuid'));
        $expiredData = $this->command(['installation_uuid' => $second['installation_uuid'], 'revision' => 1, ...$this->factor($codes[2])]);
        $expired = $admin->execute($r, 'enrollment.prepare', $owner->tenant_id, $expiredData);
        $expiredProof = OfflineSignedControl::sign(['schema_version' => 1, 'installation_uuid' => $second['installation_uuid'], 'operation_uuid' => $expiredData['operation_id'], 'authorization_digest' => hash('sha256', $expired['authorization'])], OfflineSignedControl::PROOF, $second['installation_uuid'], $secondSecret);
        $this->travel(301)->seconds();
        try {
            $this->reject(fn () => $admin->execute($r, 'enrollment.confirm', $owner->tenant_id, $this->command(['installation_uuid' => $second['installation_uuid'], 'revision' => 1, 'enrollment_uuid' => $expiredData['operation_id'], 'proof' => $expiredProof])), 409);
        } finally {
            $this->travelBack();
        }
        $this->assertSame(1, DB::table('cloud_offline_enrollments')->whereNotNull('confirmed_at')->count());
        $this->assertSame(0, DB::table('sales')->count());
    }

    private function reject(callable $f, int $status): void
    {
        try {
            $f();
            $this->fail('Expected rejection');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_signed_revocation_receipt_must_confirm_exact_delivery_operation(): void
    {
        [$owner,$actor,$r,$admin,$codes,$branch] = $this->cloudFixture();
        $admin->execute($r, 'key.bootstrap', null, $this->command(['revision' => 0, 'target_kid' => null, ...$this->factor($codes[0])]));
        $branchUuid = (string) Str::uuid();
        [$i,$secret] = $this->registerInstallation($admin, $r, $owner->tenant_id, $branch, $branchUuid);
        $data = $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, ...$this->factor($codes[1])]);
        $auth = $admin->execute($r, 'enrollment.prepare', $owner->tenant_id, $data);
        $proof = OfflineSignedControl::sign(['schema_version' => 1, 'installation_uuid' => $i['installation_uuid'], 'operation_uuid' => $data['operation_id'], 'authorization_digest' => hash('sha256', $auth['authorization'])], OfflineSignedControl::PROOF, $i['installation_uuid'], $secret);
        $admin->execute($r, 'enrollment.confirm', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'enrollment_uuid' => $data['operation_id'], 'proof' => $proof]));
        $admin->execute($r, 'policy.configure', $owner->tenant_id, $this->command(['revision' => 0, 'window_seconds' => 86400, 'device_limit' => 2]));
        $admin->execute($r, 'allocation.configure', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 1, 'policy_revision' => 1, 'commercial_revision' => 1, 'budgets' => $this->budgets(2)]));
        $admin->execute($r, 'manifest.issue', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 2, 'commercial_revision' => 1]));
        $revoke = $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 3]);
        $revoked = $admin->execute($r, 'manifest.revoke', $owner->tenant_id, $revoke);
        $body = ['schema_version' => 2, 'installation_uuid' => $i['installation_uuid'], 'tenant_uuid' => $owner->tenant->public_id, 'branch_uuid' => $branchUuid, 'license_uuid' => $i['license_uuid'], 'manifest_revision' => 2, 'digest' => $revoked['digest'], 'operation_uuid' => (string) Str::uuid(), 'phase' => 'revocation_received'];
        $bad = OfflineSignedControl::sign($body, OfflineSignedControl::RECEIPT, $i['installation_uuid'], $secret);
        $this->reject(fn () => $admin->execute($r, 'revocation.receive', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 4, 'receipt' => $bad])), 409);
        $good = OfflineSignedControl::sign([...$body, 'operation_uuid' => $revoke['operation_id']], OfflineSignedControl::RECEIPT, $i['installation_uuid'], $secret);
        $accepted = $admin->execute($r, 'revocation.receive', $owner->tenant_id, $this->command(['installation_uuid' => $i['installation_uuid'], 'revision' => 4, 'receipt' => $good]));
        $this->assertFalse($accepted['capacity_released']);
        $this->assertSame(2,$admin->inspect($r,$owner->tenant_id)['held_budgets']['employee']);
    }
}
