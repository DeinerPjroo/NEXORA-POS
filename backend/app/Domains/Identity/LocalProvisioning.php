<?php

namespace App\Domains\Identity;

use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class LocalProvisioning
{
    private function owner(User $u): User
    {
        app(LocalIdentity::class)->guard();
        $u = User::where('tenant_id', config('local_server.tenant'))->findOrFail($u->id);
        abort_unless($u->is_active && $u->role->is_owner && $u->canAccessBranch(config('local_server.branch')) && $u->tenant->status === 'active', 403, 'Esta cuenta no administra el aprovisionamiento local.');
        Gate::forUser($u)->authorize('branches.manage');

        return $u;
    }

    private function query()
    {
        return DB::table('local_identity_receipts')->where('installation_uuid', config('local_server.installation'))->where('tenant_id', config('local_server.tenant'))->where('branch_id', config('local_server.branch'));
    }

    private function seal(string $hash): string
    {
        return hash_hmac('sha256', 'local-provisioning:v1:'.$hash, config('app.key'));
    }

    private function operationalDevice(?object $device, int $status): void
    {
        abort_unless($device && app(LocalNetwork::class)->currentDevice($device), $status, 'Dispositivo sin confianza vigente; requiere un nuevo emparejamiento autorizado.');
    }

    public function prepare(User $actor, array $d): array
    {
        abort_unless(PHP_SAPI === 'cli', 403);
        $actor = $this->owner($actor);
        abort_unless(Str::isUuid($d['operation_uuid']) && is_int($d['expected_revision']) && $d['expected_revision'] >= 0 && is_int($d['seconds']) && $d['seconds'] >= 60 && $d['seconds'] <= 3600, 422);
        abort_if(array_diff(array_keys($d), ['operation_uuid', 'expected_revision', 'seconds', 'permissions', 'user_id', 'device_uuid']), 422);
        $d = array_intersect_key($d, array_flip(['operation_uuid', 'expected_revision', 'seconds', 'permissions', 'user_id', 'device_uuid']));
        ksort($d);
        $d['permissions'] = array_values(array_unique($d['permissions']));
        sort($d['permissions']);
        $fingerprint = hash('sha256', json_encode([$actor->id, $d], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $d, $fingerprint) {
            Tenant::whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();
            $actor = $this->owner($actor);
            $existing = $this->query()->where('operation_uuid', $d['operation_uuid'])->first();
            if ($existing) {
                abort_unless($existing->actor_id === $actor->id && hash_equals($existing->request_hash, $fingerprint), 409, 'El reintento debe conservar los datos originales.');

                return $this->dto($existing);
            }
            abort_if(DB::table('local_identity_receipts')->where('operation_uuid', $d['operation_uuid'])->exists(), 409);
            app(LocalIdentity::class)->clock();
            $employee = User::where('tenant_id', $actor->tenant_id)->findOrFail($d['user_id']);
            $device = DB::table('local_network_links')->where('tenant_id', $actor->tenant_id)->where('branch_id', config('local_server.branch'))->where('installation_uuid', config('local_server.installation'))->where('public_id', $d['device_uuid'])->lockForUpdate()->first();
            $this->operationalDevice($device, 403);
            abort_unless($employee->is_active && $employee->canAccessBranch(config('local_server.branch')), 403);
            abort_unless($d['permissions'] && ! array_diff($d['permissions'], $employee->role->permissions->pluck('key')->all()), 403);
            $old = DB::table('local_identity_grants')->where('installation_uuid', config('local_server.installation'))->where('user_id', $employee->id)->where('device_link_id', $device->id)->first();
            abort_unless(($old?->revision ?? 0) === $d['expected_revision'], 409);
            $p = ['version' => 1, 'operation_uuid' => $d['operation_uuid'], 'installation' => config('local_server.installation'), 'tenant_id' => $actor->tenant_id, 'branch_id' => config('local_server.branch'), 'actor_id' => $actor->id, 'user_id' => $employee->id, 'device_link_id' => $device->id, 'expected_revision' => $d['expected_revision'], 'grant_uuid' => (string) Str::uuid(), 'permissions' => $d['permissions'], 'credential_stamp' => app(LocalIdentity::class)->stamp($employee), 'issuer_stamp' => app(LocalIdentity::class)->stamp($actor), 'issued_at' => now()->format('Y-m-d H:i:s'), 'expires_at' => now()->addSeconds($d['seconds'])->format('Y-m-d H:i:s')];
            $body = json_encode($p, JSON_THROW_ON_ERROR);
            $hash = hash('sha256', $body);
            DB::table('local_identity_receipts')->insert(['operation_uuid' => $d['operation_uuid'], 'installation_uuid' => $p['installation'], 'tenant_id' => $p['tenant_id'], 'branch_id' => $p['branch_id'], 'actor_id' => $actor->id, 'user_id' => $employee->id, 'device_link_id' => $device->id, 'request_hash' => $fingerprint, 'payload_hash' => $hash, 'signature' => $this->seal($hash), 'payload' => $body, 'prepared_at' => now()]);

            return $this->dto($this->query()->where('operation_uuid', $d['operation_uuid'])->first());
        });
    }

    private function dto(object $r): array
    {
        return ['operation_uuid' => $r->operation_uuid, 'payload_hash' => $r->payload_hash, 'prepared_at' => $r->prepared_at, 'confirmed_at' => $r->confirmed_at, 'result' => $r->result ? json_decode($r->result, true) : null];
    }

    public function confirm(User $actor, string $uuid, string $hash): array
    {
        abort_unless(PHP_SAPI === 'cli', 403);
        $actor = $this->owner($actor);

        return DB::transaction(function () use ($actor, $uuid, $hash) {
            Tenant::whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();
            $actor = $this->owner($actor);
            $r = $this->query()->where('operation_uuid', $uuid)->lockForUpdate()->first();
            abort_unless($r, 404);
            abort_unless($r->actor_id === $actor->id && hash_equals($r->payload_hash, $hash) && hash_equals($hash, hash('sha256', $r->payload)) && hash_equals($r->signature, $this->seal($hash)), 409, 'Recepcion alterada o no autorizada.');
            if ($r->confirmed_at) {
                return $this->dto($r);
            }
            $p = json_decode($r->payload, true, 512, JSON_THROW_ON_ERROR);
            abort_unless($p['installation'] === config('local_server.installation') && $p['tenant_id'] === $actor->tenant_id && $p['branch_id'] === config('local_server.branch') && CarbonImmutable::parse($p['expires_at'])->isFuture(), 409, 'La autorizacion no pertenece a esta instalacion o vencio.');
            $u = User::where('tenant_id', $actor->tenant_id)->lockForUpdate()->findOrFail($p['user_id']);
            $device = DB::table('local_network_links')->where('id', $p['device_link_id'])->lockForUpdate()->first();
            $this->operationalDevice($device, 409);
            abort_unless($u->is_active && $u->canAccessBranch($p['branch_id']) && hash_equals($p['credential_stamp'], app(LocalIdentity::class)->stamp($u)) && hash_equals($p['issuer_stamp'], app(LocalIdentity::class)->stamp($actor)), 409, 'Credenciales, dispositivo o permisos cambiaron.');
            $g = app(LocalIdentity::class)->installConfirmed($actor, $p);
            $result = json_encode(['grant_uuid' => $g->public_id, 'revision' => $g->revision, 'expires_at' => $g->expires_at], JSON_THROW_ON_ERROR);
            $this->query()->where('operation_uuid', $uuid)->update(['confirmed_at' => now(), 'result' => $result]);

            return $this->dto($this->query()->where('operation_uuid', $uuid)->first());
        });
    }

    public function status(User $actor): array
    {
        $actor = $this->owner($actor);

        return $this->query()->orderByDesc('prepared_at')->limit(100)->get()->map(function ($r) {
            $g = DB::table('local_identity_grants')->where('installation_uuid', $r->installation_uuid)->where('user_id', $r->user_id)->where('device_link_id', $r->device_link_id)->first();
            $state = ! $r->confirmed_at ? 'pending' : (! $g ? 'unavailable' : ($g->revoked_at ? 'revoked' : (CarbonImmutable::parse($g->expires_at)->isPast() ? 'expired' : 'confirmed')));
            if ($state === 'confirmed' && ($r->result && json_decode($r->result, true)['revision'] !== $g->revision)) {
                $state = 'superseded';
            }
            $valid = hash_equals($r->payload_hash, hash('sha256', $r->payload)) && hash_equals($r->signature, $this->seal($r->payload_hash));
            if (! $valid) {
                $state = 'unavailable';
            } elseif (! $r->confirmed_at && CarbonImmutable::parse(json_decode($r->payload, true)['expires_at'])->isPast()) {
                $state = 'expired';
            }
            $u = User::where('tenant_id', $r->tenant_id)->find($r->user_id);
            if ($state === 'confirmed' && (! $u || ! $u->is_active || ! hash_equals($g->credential_stamp, app(LocalIdentity::class)->stamp($u)))) {
                $state = 'reauthorization_required';
            }

            if ($state === 'confirmed') {
                $issuer = User::where('tenant_id', $r->tenant_id)->find($g->issuer_id);
                $device = DB::table('local_network_links')->where('id', $r->device_link_id)->first();
                if (! $issuer || ! $issuer->is_active || ! hash_equals($g->issuer_stamp, app(LocalIdentity::class)->stamp($issuer)) || ! $device || $device->state !== 'claimed' || ! CarbonImmutable::parse($device->device_expires_at)->isFuture()) {
                    $state = 'reauthorization_required';
                }
            }

            return [...$this->dto($r), 'state' => $state, 'employee' => $u?->name, 'role' => $u?->role?->name, 'current_revision' => $g?->revision];
        })->all();
    }
}
