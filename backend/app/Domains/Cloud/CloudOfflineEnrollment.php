<?php

namespace App\Domains\Cloud;

use App\Domains\Identity\OfflineManifestVerifier;
use App\Domains\Identity\OfflineSignedControl;
use App\Models\CloudUser;
use Illuminate\Support\Facades\DB;

final class CloudOfflineEnrollment
{
    public function prepare(object $i, #[\SensitiveParameter] array $d, CloudUser $actor, CloudOfflineSigningCustody $custody): array
    {
        abort_unless($i->state === 'registered' && ! $i->security_hold, 409);
        abort_if(DB::table('cloud_offline_enrollments')->where('installation_uuid', $i->installation_uuid)->whereNotNull('confirmed_at')->exists(), 409, 'Installation already enrolled; do not replace its trust.');
        app(CloudMultiFactor::class)->verifySensitive($actor, $d);
        $pub = $custody->publicSet();
        $issued = now()->timestamp;
        $payload = ['schema_version' => 1, 'operation_uuid' => $d['operation_id'], 'nonce' => bin2hex(random_bytes(32)), 'installation_uuid' => $i->installation_uuid, 'tenant_uuid' => $i->tenant_uuid, 'branch_uuid' => $i->branch_uuid, 'license_uuid' => $i->license_uuid, 'receipt_public' => $i->receipt_public, 'root_fingerprint' => $pub['root_fingerprint'], 'issued_at' => $issued, 'expires_at' => $issued + 300];
        $authorization = $custody->enrollment($payload);
        DB::table('cloud_offline_enrollments')->insert(['operation_uuid' => $d['operation_id'], 'tenant_id' => $i->tenant_id, 'installation_uuid' => $i->installation_uuid, 'actor_id' => $actor->id, 'actor_version' => $actor->auth_version, 'digest' => hash('sha256', $authorization), 'authorization' => $authorization, 'expires_at' => now()->setTimestamp($issued + 300)]);

        return ['authorization' => $authorization, 'public_set' => $pub, 'expires_at' => $payload['expires_at']];
    }

    public function confirm(object $i, array $d, CloudUser $actor): array
    {
        $e = DB::table('cloud_offline_enrollments')->where('operation_uuid', $d['enrollment_uuid'])->where('tenant_id', $i->tenant_id)->where('installation_uuid', $i->installation_uuid)->lockForUpdate()->first();
        abort_unless($e && $e->actor_id === $actor->id && $e->actor_version === $actor->auth_version && ! $e->confirmed_at && now()->lt($e->expires_at), 409);
        try {
            $p = OfflineSignedControl::verify($d['proof'], OfflineSignedControl::PROOF, [$i->installation_uuid => OfflineManifestVerifier::decode64($i->receipt_public)]);
        } catch (\InvalidArgumentException|\JsonException|\TypeError $ex) {
            abort(422, 'Enrollment proof invalid.');
        }
        abort_unless($p === ['authorization_digest' => $e->digest, 'installation_uuid' => $i->installation_uuid, 'operation_uuid' => $e->operation_uuid, 'schema_version' => 1], 409);
        DB::table('cloud_offline_enrollments')->where('operation_uuid', $e->operation_uuid)->update(['confirmed_at' => now(), 'proof_digest' => hash('sha256', $d['proof'])]);

        return ['installation_uuid' => $i->installation_uuid, 'enrollment_uuid' => $e->operation_uuid, 'confirmed' => true, 'revision' => $i->revision];
    }
}
