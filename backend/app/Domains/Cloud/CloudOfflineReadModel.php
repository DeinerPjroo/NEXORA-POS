<?php

namespace App\Domains\Cloud;

use App\Domains\Identity\OfflineManifestVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

// Query-only projection. Never used to authorize rights or financial operations.
final class CloudOfflineReadModel
{
    public static function columns(array $claims): array
    {
        return ['deployment' => $claims['deployment'], 'contract_starts_at' => $claims['not_before'], 'contract_expires_at' => $claims['expires_at']];
    }

    public static function backfill(): void
    {
        DB::table('cloud_offline_issuances')->whereNull('deployment')->orderBy('id')->chunkById(50, function ($rows) {
            foreach ($rows as $row) {
                $public = DB::table('cloud_offline_keys')->where('kid', $row->kid)->value('public_key');
                if (! $public) {
                    throw new \DomainException('Historical signing key missing; projection not inferred.');
                }
                $verified = OfflineManifestVerifier::verify($row->compact, [$row->kid => OfflineManifestVerifier::decode64($public)]);
                $i = DB::table('cloud_offline_installations')->where('tenant_id', $row->tenant_id)->where('installation_uuid', $row->installation_uuid)->first();
                if (! $i || $verified->claims['installation_uuid'] !== $i->installation_uuid || $verified->claims['tenant_uuid'] !== $i->tenant_uuid || $verified->claims['branch_uuid'] !== $i->branch_uuid || $verified->claims['license_uuid'] !== $i->license_uuid || $verified->claims['revision'] !== $row->revision || ! hash_equals($row->digest, $verified->digest)) {
                    throw new \DomainException('Historical projection binding mismatch.');
                }
                DB::table('cloud_offline_issuances')->where('id', $row->id)->update(self::columns($verified->claims));
            }
        });
    }

    public static function page(int $tenant, array $input): array
    {
        $f = Validator::make($input, ['page' => 'sometimes|integer|min:1|max:1000000', 'branch_id' => 'sometimes|integer|min:1', 'modality' => 'sometimes|in:local_cloud,web,local_permanent', 'commercial_state' => 'sometimes|in:active,expired,offline_expired,scheduled,revoked,restricted,unissued,unverified,web_only,permanent_not_enabled', 'installation_state' => 'sometimes|in:registered,allocated,active,revocation_issued,revocation_received,released'])->validate();
        $now = (int) now()->timestamp;
        $state = "CASE WHEN i.security_hold=1 THEN 'restricted' WHEN m.revision IS NULL THEN 'unissued' WHEN m.status='revoked' THEN 'revoked' WHEN m.deployment IS NULL THEN 'unverified' WHEN m.deployment='web' THEN 'web_only' WHEN m.deployment='local_permanent' THEN 'permanent_not_enabled' WHEN m.contract_starts_at>$now THEN 'scheduled' WHEN m.contract_expires_at<=$now THEN 'expired' WHEN m.offline_deadline<=$now THEN 'offline_expired' ELSE 'active' END";
        $q = DB::table('cloud_offline_installations as i')->leftJoin('cloud_offline_issuances as m', function ($j) {
            $j->on('m.tenant_id', '=', 'i.tenant_id')->on('m.installation_uuid', '=', 'i.installation_uuid')->on('m.revision', '=', 'i.manifest_revision');
        })->where('i.tenant_id', $tenant);
        if (isset($f['branch_id'])) {
            $q->where('i.branch_id', $f['branch_id']);
        }
        if (isset($f['modality'])) {
            $q->where('m.deployment', $f['modality']);
        }
        if (isset($f['installation_state'])) {
            $q->where('i.state', $f['installation_state']);
        }
        if (isset($f['commercial_state'])) {
            $q->whereRaw("($state) = ?", [$f['commercial_state']]);
        }
        $page = (int) ($f['page'] ?? 1);
        $total = (clone $q)->count();
        $rows = $q->orderBy('i.installation_uuid')->offset(($page - 1) * 100)->limit(100)->select('i.*', 'm.deployment as modality', 'm.contract_expires_at', 'm.offline_deadline', 'm.created_at as issuance_created_at')->selectRaw("$state as commercial_state")->get()->map(fn ($i) => [...(array) $i, 'installation_state' => $i->state, 'effective_state' => $i->commercial_state, 'last_issuance' => $i->manifest_revision ? ['revision' => $i->manifest_revision, 'expires_at' => $i->contract_expires_at, 'offline_deadline' => $i->offline_deadline, 'created_at' => $i->issuance_created_at] : null])->all();

        return ['installations' => $rows, 'installations_total' => $total, 'page' => $page, 'installations_limit' => 100, 'filters' => $f, 'evaluated_at' => now()->toISOString()];
    }
}
