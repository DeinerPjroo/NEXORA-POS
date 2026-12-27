<?php

namespace App\Domains\Identity;

use App\Domains\Cloud\OfflineOperationAccess;
use App\Domains\Cloud\OfflineOperationalContext;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

final class OfflineRuntimeLicense
{
    public function withLaboratoryFinancialScope(User $u, callable $fn): mixed
    {
        // Same ephemeral CLI/testing authority as B4-D, using the real sealed
        // runtime catalog and journal instead of a parallel test signer.
        RuntimeCommercialGuard::check();
        abort_unless(PHP_SAPI === 'cli' && app()->environment('testing') && getenv('NEXORA_OFFLINE_FINANCIAL_TEST') === '6-B4-D', 403);
        $this->owner($u);
        $current = $this->forEmployee($u);
        abort_unless(isset($current['claims']) && ! in_array($current['status'], ['revoked', 'quarantined', 'restricted', 'pending_or_interrupted', 'web_only', 'permanent_not_enabled'], true), 423);
        [$state, $keys, $journalKeys] = $this->trust();

        return OfflineOperationalContext::forTest($u, new OfflineLicenseLedger($keys, $journalKeys), $fn);
    }

    private function owner(User $u): void
    {
        RuntimeCommercialGuard::check();
        app(TenantContext::class)->run($u->tenant_id, function () use ($u) {
            $u->refresh();
            abort_unless($u->is_active && $u->tenant_id === config('local_server.tenant') && $u->role->is_owner && $u->canAccessBranch(config('local_server.branch')), 403);
            Gate::forUser($u)->authorize('branches.manage');
        });
    }

    private function vault(string $action, array $input = []): array
    {
        $root = RuntimeCommercialGuard::check();
        // The bridge belongs to the repository, never an input-selected executable.
        $script = dirname(\NexoraEvaluationDatabaseIdentity::ROOT, 2).'/local-server/commercial-vault.mjs';
        $process = new Process(['C:/Program Files/nodejs/node.exe', $script, $root, $action], base_path());
        $process->setInput(json_encode($input, JSON_THROW_ON_ERROR))->setTimeout(30)->run();
        abort_unless($process->isSuccessful(), 423, 'Identidad o confianza local no disponible; recuperacion administrativa requerida.');

        return json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function factors(User $u, #[\SensitiveParameter] array $d): void
    {
        DB::transaction(function () use ($u, $d) {
            $locked = User::where('tenant_id', $u->tenant_id)->whereKey($u->id)->lockForUpdate()->firstOrFail();
            abort_unless(Hash::check($d['current_password'] ?? '', $locked->password), 422);
            if ($locked->mfa_enabled_at) {
                app(MultiFactor::class)->verifyLocalFactor($locked, $d['method'] ?? '', $d['credential'] ?? '');
            }
        });
    }

    public function initialize(User $u, #[\SensitiveParameter] array $d): array
    {
        $this->owner($u);
        $this->factors($u, $d);
        abort_if(DB::table('offline_commercial_bindings')->where('installation_uuid', config('local_server.installation'))->exists(), 409, 'No regenerar identidad; recuperar expresamente.');
        $v = $this->vault('initialize');
        Audit::record('local.commercial_identity_created', 'Private DPAPI receipt identity initialized.', $u, ['installation' => config('local_server.installation')]);

        return $v;
    }

    public function enroll(User $u, #[\SensitiveParameter] array $d): array
    {
        $this->owner($u);
        $this->factors($u, $d);
        app(LocalIdentity::class)->clock();
        $public = $d['public_set'];
        abort_unless(is_string($d['expected_fingerprint']) && preg_match('/\A[a-f0-9]{64}\z/', $d['expected_fingerprint']) && hash_equals($d['expected_fingerprint'], hash('sha256', OfflineManifestVerifier::decode64($public['root_public']))), 422);
        $keys = OfflinePublicKeySet::verify($public['bundle'], $public['root_kid'], OfflineManifestVerifier::decode64($public['root_public']));
        $c = OfflineSignedControl::verify($d['authorization'], OfflineSignedControl::ENROLLMENT, $keys['public_keys']);
        OfflineLicenseClaims::keys($c, ['schema_version', 'operation_uuid', 'nonce', 'installation_uuid', 'tenant_uuid', 'branch_uuid', 'license_uuid', 'receipt_public', 'root_fingerprint', 'issued_at', 'expires_at']);
        $identity = $this->vault('status');
        abort_unless($c['schema_version'] === 1 && Str::isUuid($c['operation_uuid']) && is_string($c['nonce']) && preg_match('/\A[a-f0-9]{64}\z/', $c['nonce']) && $c['installation_uuid'] === config('local_server.installation') && $c['tenant_uuid'] === $u->tenant->public_id && $c['receipt_public'] === $identity['receipt_public'] && $c['root_fingerprint'] === $d['expected_fingerprint'] && is_int($c['issued_at']) && is_int($c['expires_at']) && $c['issued_at'] <= now()->timestamp && $c['expires_at'] > now()->timestamp && $c['expires_at'] - $c['issued_at'] === 300, 409);
        $binding = array_intersect_key($c, array_flip(['installation_uuid', 'tenant_uuid', 'branch_uuid', 'license_uuid']));
        $state = ['installation' => config('local_server.installation'), 'revision' => $keys['revision'], 'bundle' => $public['bundle'], 'root_kid' => $public['root_kid'], 'root_public' => $public['root_public'], 'binding' => $binding, 'authorization_digest' => hash('sha256', $d['authorization']), 'anchor' => ['fingerprint' => $d['expected_fingerprint'], 'binding' => $binding]];
        if ($identity['trust']) {
            abort_unless(hash_equals($identity['trust']['authorization_digest'], $state['authorization_digest']), 409, 'No reutilizar enrolamiento para reemplazar confianza.');
        }
        $this->vault('trust', ['state' => $state]);
        (new OfflineLicenseLedger($keys['public_keys']))->register($u, $binding);
        Audit::record('local.commercial_trust_enrolled', 'Root fingerprint explicitly confirmed by authorized owner.', $u, ['installation' => $c['installation_uuid'], 'enrollment' => $c['operation_uuid'], 'root_fingerprint' => $d['expected_fingerprint']]);

        return ['proof' => $this->sign(['schema_version' => 1, 'installation_uuid' => $c['installation_uuid'], 'operation_uuid' => $c['operation_uuid'], 'authorization_digest' => $state['authorization_digest']], OfflineSignedControl::PROOF), 'enrollment_uuid' => $c['operation_uuid']];
    }

    private function sign(array $body, string $type): string
    {
        $message = OfflineManifestVerifier::encode64(OfflineCanonicalJson::encode(['alg' => 'Ed25519', 'kid' => config('local_server.installation'), 'typ' => $type])).'.'.OfflineManifestVerifier::encode64(OfflineCanonicalJson::encode($body));

        return $this->vault('sign', ['message' => $message])['compact'];
    }

    private function trust(): array
    {
        $identity = $this->vault('status');
        $s = $identity['trust'];
        abort_unless($s, 423, 'Root trust missing.');
        $keys = OfflinePublicKeySet::verify($s['bundle'], $s['root_kid'], OfflineManifestVerifier::decode64($s['root_public']));
        $all = [];
        foreach ($keys['states'] as $k) {
            $all[$k['kid']] = OfflineManifestVerifier::decode64($k['public_key']);
        }

        return [$s, $keys['public_keys'], $all, $identity];
    }

    public function updateKeys(User $u, array $d): array
    {
        $this->owner($u);
        app(LocalIdentity::class)->clock();
        [$s] = $this->trust();
        $old = ['revision' => $s['revision'], 'digest' => hash('sha256', $s['bundle'])];
        $keys = OfflinePublicKeySet::verify($d['bundle'], $s['root_kid'], OfflineManifestVerifier::decode64($s['root_public']), $old);
        $this->vault('trust', ['state' => [...$s, 'revision' => $keys['revision'], 'bundle' => $d['bundle']]]);
        Audit::record('local.commercial_keys_updated', 'Verified root-signed keyset persisted.', $u, ['revision' => $keys['revision']]);

        return ['revision' => $keys['revision'], 'digest' => $keys['digest']];
    }

    public function receive(User $u, array $d, ?callable $afterDurable = null): array
    {
        $this->owner($u);
        [$s,$keys,$journalKeys,$identity] = $this->trust();
        $incoming = OfflineManifestVerifier::verify($d['compact'], $keys);
        abort_unless($incoming->claims['revision'] >= ($identity['manifest_floor'] ?? 0) && ($incoming->claims['revision'] !== ($identity['manifest_floor'] ?? 0) || hash_equals($identity['manifest_digest'], $incoming->digest)), 409, 'Sealed receipt floor rejects rollback.');
        $ledger = new OfflineLicenseLedger($keys, $journalKeys);
        $result = $ledger->receive($u, $d['compact'], $d['operation_uuid']);
        $row = DB::table('offline_commercial_bindings')->where('installation_uuid', config('local_server.installation'))->first();
        $receipt = DB::table('offline_commercial_receipts')->where('installation_uuid', $row->installation_uuid)->where('revision', $result['revision'])->first();
        abort_unless($receipt && $row->revision === $result['revision'] && hash_equals($row->digest, $result['digest']), 409, 'Only durable current receipt may be signed.');
        if ($afterDurable) {
            $afterDurable();
        }
        $v = OfflineManifestVerifier::verify($row->signed_manifest, $keys);
        $body = [...$s['binding'], 'schema_version' => 2, 'manifest_revision' => $row->revision, 'digest' => $row->digest, 'operation_uuid' => $receipt->operation_uuid, 'phase' => $v->claims['status'] === 'revoked' ? 'revocation_received' : 'manifest_received'];

        return [...$result, 'receipt' => $this->sign($body, OfflineSignedControl::RECEIPT), 'financial_operations_enabled' => false];
    }

    public function status(User $u): array
    {
        $this->owner($u);

        return $this->readState($u);
    }

    public function operationalStatus(User $u): array
    {
        return OfflineOperationAccess::summary($u, $this->status($u));
    }

    public function forEmployee(User $u): array
    {
        RuntimeCommercialGuard::check();
        abort_unless($u->is_active && $u->tenant_id === config('local_server.tenant') && $u->canAccessBranch(config('local_server.branch')), 403);

        return $this->readState($u);
    }

    private function readState(User $u): array
    {
        try {
            [$s,$keys,$journalKeys,$identity] = $this->trust();
            $state = (new OfflineLicenseLedger($keys, $journalKeys))->authorizedSnapshot($u);
            $row = DB::table('offline_commercial_bindings')->where('installation_uuid', config('local_server.installation'))->first();
            abort_unless($row && (($identity['manifest_floor'] ?? 0) === 0 || ($row->revision >= ($identity['manifest_floor'] ?? 0) && ($row->revision !== ($identity['manifest_floor'] ?? 0) || hash_equals($identity['manifest_digest'], $row->digest)))), 423, 'SQL is older than sealed receipt floor.');

            $last = DB::table('offline_commercial_receipts')->where('installation_uuid', config('local_server.installation'))->orderByDesc('revision')->value('created_at');

            return [...$state, 'last_validation' => $last, 'trust_state' => 'verified', 'quarantined' => ($state['status'] ?? null) === 'quarantined', 'revocation_received' => ($state['status'] ?? null) === 'revoked', 'trust_revision' => $s['revision'], 'root_fingerprint' => $s['anchor']['fingerprint'], 'financial_operations_enabled' => false];
        } catch (\Throwable $e) {
            return ['status' => 'restricted', 'can_start' => false, 'restriction' => 'trust_or_journal_unavailable', 'financial_operations_enabled' => false];
        }
    }

    public function confirmRecovery(User $u, #[\SensitiveParameter] array $d): array
    {
        $this->owner($u);
        $this->factors($u, $d);
        app(LocalIdentity::class)->clock();
        [$s] = $this->trust();
        abort_unless(is_string($d['expected_fingerprint'] ?? null) && hash_equals($s['anchor']['fingerprint'], $d['expected_fingerprint']), 409);
        $state = $this->status($u);
        abort_unless(isset($state['revision']) && ! in_array($state['status'], ['restricted', 'pending_or_interrupted', 'quarantined'], true), 423, 'Restore original evidence; no reset or replacement allowed.');
        Audit::record('local.commercial_recovery_verified', 'Original sealed identity and journal verified without resetting rights.', $u, ['revision' => $state['revision'], 'status' => $state['status'], 'root_fingerprint' => $s['anchor']['fingerprint']]);

        return ['recovery_verified' => true, 'status' => $state['status'], 'revision' => $state['revision'], 'financial_operations_enabled' => false];
    }
}
