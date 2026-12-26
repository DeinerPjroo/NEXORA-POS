<?php

namespace App\Domains\Identity;

use App\Domains\Tenancy\TenantContext;
use App\Models\Tenant;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// First6-B4 integration: registered testing3322 only. No HTTP, main activation,
// subscription engine, business mutation or fallback to legacy entitlements.
final class OfflineLicenseLedger
{
    public function __construct(private readonly array $trustedPublicKeys, private readonly ?array $journalPublicKeys = null) {}

    private function guard(): void
    {
        if (getenv('NEXORA_LOCAL_COMMERCIAL_ROOT')) {
            RuntimeCommercialGuard::check();

            return;
        }
        abort_unless(PHP_SAPI === 'cli' && app()->environment('testing') && getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') === '6-B4', 503);
        app(LocalIdentity::class)->guard();
        $manifest = \NexoraEvaluationDatabaseIdentity::runManifest(DB::getDatabaseName(), true);
        if (($manifest['local_financial'] ?? false) && getenv('NEXORA_OFFLINE_FINANCIAL_TEST') === '6-B4-D' && in_array($manifest['filter'], ['OfflineOperationalIntegrationTest', 'OfflineOperationalConcurrencyTest::test_concurrent_expired_payments_preserve_balance_and_idempotency'], true)) {
            return;
        }
        abort_unless(($manifest['local_commercial'] ?? false) && in_array($manifest['filter'], ['OfflineCommercialLicenseTest', 'OfflineCommercialLicenseConcurrencyTest::test_replayed_signed_revision_is_applied_once', 'CloudOfflineRecipientTest'], true), 503);
    }

    private function owner(User $actor): User
    {
        abort_unless($actor->tenant_id === config('local_server.tenant'), 403);

        return app(TenantContext::class)->run($actor->tenant_id, function () use ($actor) {
            $user = User::where('id', $actor->id)->where('tenant_id', $actor->tenant_id)->firstOrFail();
            abort_unless($user->is_active && $user->role->is_owner && $user->canAccessBranch(config('local_server.branch')), 403);

            return $user;
        });
    }

    public function register(User $actor, array $binding): void
    {
        $this->guard();
        $actor = $this->owner($actor);
        OfflineLicenseClaims::keys($binding, ['license_uuid', 'tenant_uuid', 'branch_uuid', 'installation_uuid']);
        foreach ($binding as $uuid) {
            abort_unless(is_string($uuid) && Str::isUuid($uuid) && strtolower($uuid) === $uuid, 422);
        }
        abort_unless($binding['installation_uuid'] === config('local_server.installation') && $binding['tenant_uuid'] === $actor->tenant->public_id, 403);
        app(TenantContext::class)->run($actor->tenant_id, function () use ($actor, $binding) {
            DB::transaction(function () use ($actor, $binding) {
                Tenant::whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();
                $row = DB::table('offline_commercial_bindings')->where('installation_uuid', $binding['installation_uuid'])->first();
                if ($row) {
                    abort_unless($row->branch_id === config('local_server.branch'), 409);
                    foreach ($binding as $k => $v) {
                        abort_unless($v === $row->$k && $row->tenant_id === $actor->tenant_id, 409);
                    }

                    return;
                }
                DB::table('offline_commercial_bindings')->insert([...$binding, 'tenant_id' => $actor->tenant_id, 'branch_id' => config('local_server.branch'), 'created_at' => now()]);
                Audit::record('local.commercial_binding_registered', 'Synthetic commercial installation registered without rights.', $actor, ['installation' => $binding['installation_uuid']]);
            });
        });
    }

    private function binding(object $row): array
    {
        return ['license_uuid' => $row->license_uuid, 'tenant_uuid' => $row->tenant_uuid, 'branch_uuid' => $row->branch_uuid, 'installation_uuid' => $row->installation_uuid];
    }

    private function query(User $actor)
    {
        return DB::table('offline_commercial_bindings')->where('tenant_id', $actor->tenant_id)->where('branch_id', config('local_server.branch'))->where('installation_uuid', config('local_server.installation'));
    }

    private function directory(object $row): string
    {
        if (getenv('NEXORA_LOCAL_COMMERCIAL_ROOT')) {
            return RuntimeCommercialGuard::check().'/commercial/journal';
        }

        return \NexoraEvaluationDatabaseIdentity::ROOT.'/runs/'.DB::getDatabaseName().'.commercial/'.$row->installation_uuid;
    }

    private function floor(object $row): ?VerifiedOfflineManifest
    {
        $files = glob($this->directory($row).'/*.jws');
        if (count($files) > 10000) {
            throw new DomainException('Commercial journal requires controlled archival; no truncation.');
        }
        $highest = 0;
        $latest = null;
        foreach ($files as $file) {
            if (! preg_match('/\A([1-9][0-9]{0,9})-([a-f0-9]{64})\.jws\z/', basename($file), $m)) {
                throw new DomainException('Commercial journal file not recognized.');
            }
            if ((int) $m[1] === $highest) {
                throw new DomainException('Conflicting commercial journal revision.');
            }
            if ((int) $m[1] > $highest) {
                $highest = (int) $m[1];
                $latest = [$file, $m[2]];
            }
        }
        if ($latest === null) {
            if ($row->revision > 0) {
                throw new DomainException('Commercial journal missing; restore/re-enrollment required.');
            }

            return null;
        }
        if (filesize($latest[0]) > 100000) {
            throw new DomainException('Commercial journal file too large.');
        }
        $v = OfflineManifestVerifier::verify(file_get_contents($latest[0]), $this->journalPublicKeys ?? $this->trustedPublicKeys);
        OfflineCommercialPolicy::assertBinding($v, $this->binding($row));
        if ($v->claims['revision'] !== $highest || ! hash_equals($v->digest, $latest[1]) || $highest < $row->revision || ($highest === $row->revision && ! hash_equals($v->digest, $row->digest))) {
            throw new DomainException('Commercial journal/database mismatch.');
        }

        return $v;
    }

    private function writeMarker(object $row, string $compact, VerifiedOfflineManifest $v): void
    {
        $dir = $this->directory($row);
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new DomainException('Cannot preserve commercial journal.');
        }
        $path = $dir.'/'.$v->claims['revision'].'-'.$v->digest.'.jws';
        if (is_file($path)) {
            if (! hash_equals(hash_file('sha256', $path), $v->digest)) {
                throw new DomainException('Commercial journal changed.');
            }

            return;
        }
        $tmp = $dir.'/'.Str::uuid().'.pending';
        $handle = fopen($tmp, 'xb');
        try {
            if ($handle === false || fwrite($handle, $compact) !== strlen($compact) || ! fflush($handle) || ! fsync($handle)) {
                throw new DomainException('Commercial journal write failed.');
            }
            fclose($handle);
            $handle = false;
            if (! rename($tmp, $path)) {
                throw new DomainException('Commercial journal publication failed.');
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            // Only this call's unpublished temporary file; never a signed marker.
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    public function receive(User $actor, string $compact, string $operation): array
    {
        $this->guard();
        $actor = $this->owner($actor);
        abort_unless(Str::isUuid($operation), 422);
        $v = OfflineManifestVerifier::verify($compact, $this->trustedPublicKeys);
        app(LocalIdentity::class)->clock();

        return app(TenantContext::class)->run($actor->tenant_id, function () use ($actor, $v, $compact, $operation) {
            return DB::transaction(function () use ($actor, $v, $compact, $operation) {
                Tenant::whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();
                $this->owner($actor);
                $row = $this->query($actor)->lockForUpdate()->first();
                abort_unless($row, 404);
                OfflineCommercialPolicy::assertBinding($v, $this->binding($row));
                $floor = $this->floor($row);
                if ($floor && $floor->claims['revision'] > $row->revision && ! hash_equals($v->digest, $floor->digest)) {
                    throw new DomainException('Interrupted import requires its exact signed revision.');
                }
                $receipt = DB::table('offline_commercial_receipts')->where('operation_uuid', $operation)->first();
                if ($receipt) {
                    abort_unless($receipt->tenant_id === $actor->tenant_id && $receipt->actor_id === $actor->id && $receipt->installation_uuid === $row->installation_uuid && hash_equals($receipt->request_hash, $v->digest), 409);

                    return json_decode($receipt->result, true, 512, JSON_THROW_ON_ERROR);
                }
                $prior = $row->revision ? ['revision' => $row->revision, 'commercial_revision' => $row->commercial_revision, 'digest' => $row->digest] : null;
                $decision = OfflineRevisionGate::compare($v, $this->binding($row), $prior);
                if (! $decision['changed']) {
                    $existing = DB::table('offline_commercial_receipts')->where('installation_uuid', $row->installation_uuid)->where('revision', $row->revision)->first();
                    abort_unless($existing, 409);

                    return json_decode($existing->result, true, 512, JSON_THROW_ON_ERROR);
                }
                // Marker precedes SQL commit. Crash/rollback leaves a higher floor
                // and blocks old rights until an exact signed retry commits.
                $this->writeMarker($row, $compact, $v);
                $this->query($actor)->update(['revision' => $v->claims['revision'], 'commercial_revision' => $v->claims['commercial_revision'], 'digest' => $v->digest, 'key_id' => $v->keyId, 'signed_manifest' => $compact]);
                $result = ['installation_uuid' => $row->installation_uuid, 'revision' => $v->claims['revision'], 'digest' => $v->digest, 'offline_deadline' => $v->claims['offline_deadline']];
                DB::table('offline_commercial_receipts')->insert(['operation_uuid' => $operation, 'installation_uuid' => $row->installation_uuid, 'tenant_id' => $actor->tenant_id, 'actor_id' => $actor->id, 'revision' => $v->claims['revision'], 'request_hash' => $v->digest, 'result' => json_encode($result, JSON_THROW_ON_ERROR), 'created_at' => now()]);
                Audit::record('local.commercial_manifest_received', 'Verified synthetic signed commercial revision received.', $actor, $result);

                return $result;
            });
        });
    }

    public function current(User $actor): array
    {
        return $this->decision($actor, true);
    }

    public function authorizedSnapshot(User $actor): array
    {
        return $this->decision($actor, false);
    }

    private function decision(User $actor, bool $administrative): array
    {
        $this->guard();
        if ($administrative) {
            $actor = $this->owner($actor);
        } else {
            abort_unless($actor->is_active && $actor->tenant_id === config('local_server.tenant') && $actor->canAccessBranch(config('local_server.branch')), 403);
        }
        $trusted = true;
        try {
            app(LocalIdentity::class)->clock();
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() !== 423) {
                throw $e;
            }
            $trusted = false;
        }

        return DB::transaction(function () use ($actor, $trusted) {
            Tenant::whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();
            $row = $this->query($actor)->lockForUpdate()->first();
            abort_unless($row, 404);
            $floor = $this->floor($row);
            if ($row->revision === 0 || ! $floor || $floor->claims['revision'] !== $row->revision) {
                return ['status' => 'pending_or_interrupted', 'can_start' => false, 'existing_operations_preserved' => true];
            }
            $v = OfflineManifestVerifier::verify($row->signed_manifest, $this->trustedPublicKeys);

            return [...OfflineCommercialPolicy::state($v, $this->binding($row), now()->timestamp, $trusted), 'revision' => $row->revision, 'claims' => $v->claims];
        });
    }
}
