<?php

namespace App\Domains\Identity;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

// Local experimental grants only. Not a Cloud license, imported password or offline commercial manifest.
final class LocalIdentity
{
    public function guard(): void
    {
        abort_unless(app()->environment('local', 'testing') && ! config('database.connections.mysql.read') && ! config('database.connections.mysql.write') && config('database.connections.mysql.host') === '127.0.0.1' && ! config('database.connections.mysql.url') && ! config('database.connections.mysql.unix_socket'), 503);
        abort_unless(config('local_server.identity_experiment') && config('local_server.network') && getenv('NEXORA_IDENTITY_LOCAL_SANDBOX') === '6-B3' && (string) config('database.connections.mysql.port') === '3322' && preg_match('/\Anexora_test_[a-f0-9]{16}\z/', DB::getDatabaseName()) && Str::isUuid(config('local_server.boot_uuid')), 503, 'Identidad local experimental no disponible.');
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        $identity = (array) DB::selectOne('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,@@version version');
        abort_unless((int) $identity['port'] === 3322 && (int) $identity['recovery'] === 0 && str_starts_with($identity['version'], '11.4.14-MariaDB') && strtolower(rtrim(str_replace('\\', '/', $identity['datadir']), '/')) === strtolower(str_replace('\\', '/', \NexoraEvaluationDatabaseIdentity::DATA)), 503);
    }

    public function stamp(User $u): string
    {
        $u->load('role.permissions');
        $permissions = $u->role->permissions->pluck('key')->sort()->values()->all();

        return hash_hmac('sha256', json_encode([$u->id, $u->tenant_id, $u->is_active, $u->role_id, $u->employee_revision, $u->security_revision, $u->mfa_version, $u->password, $u->pin_hash, $u->mfa_enabled_at?->toISOString(), $permissions], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function signature(object $g): string
    {
        return hash_hmac('sha256', json_encode([$g->public_id, $g->installation_uuid, (int) $g->tenant_id, (int) $g->branch_id, (int) $g->user_id, (int) $g->device_link_id, (int) $g->issuer_id, $g->permissions, $g->credential_stamp, $g->issuer_stamp, (int) $g->revision, $g->issued_at, $g->expires_at], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function event(int $tenant, string $kind, ?string $grant = null, ?int $actor = null): void
    {
        DB::table('local_identity_events')->insert(['installation_uuid' => config('local_server.installation'), 'tenant_id' => $tenant, 'kind' => $kind, 'grant_uuid' => $grant, 'actor_id' => $actor, 'created_at' => now()]);
    }

    public function anchor(User $owner): void
    {
        $this->guard();
        abort_unless(PHP_SAPI === 'cli' && $owner->is_active && $owner->tenant_id === config('local_server.tenant') && $owner->role->is_owner, 403);
        DB::table('local_identity_clocks')->updateOrInsert(['installation_uuid' => config('local_server.installation')], ['boot_uuid' => config('local_server.boot_uuid'), 'last_wall' => now()->timestamp, 'anchor_wall' => now()->timestamp, 'anchor_tick' => hrtime(true), 'quarantined' => false]);
        $this->event($owner->tenant_id, 'experimental_time_anchor', null, $owner->id);
    }

    public function clock(): void
    {
        $this->guard();
        // Commit quarantine outside an authorization rollback. Backwards time never extends a grant.
        config(['database.connections.local_identity_clock' => config('database.connections.mysql')]);
        $clock = DB::connection('local_identity_clock');
        $evidence = null;
        $ok = $clock->transaction(function () use ($clock, &$evidence) {
            $c = $clock->table('local_identity_clocks')->where('installation_uuid', config('local_server.installation'))->lockForUpdate()->first();
            if (! $c || $c->quarantined) {
                return false;
            }
            // One sample pair under the same lock; integer seconds/nanoseconds.
            $sample = LocalClockEvidence::sample($c, config('local_server.boot_uuid'), now()->timestamp, hrtime(true));
            if ($sample['reason'] !== null) {
                $evidence = $sample;
                $clock->table('local_identity_clocks')->where('installation_uuid', $c->installation_uuid)->update(['quarantined' => true]);
                $clock->table('local_identity_clock_events')->insert(['installation_uuid' => $c->installation_uuid, 'kind' => 'clock_quarantined', 'created_at' => now()]);

                return false;
            }
            $clock->table('local_identity_clocks')->where('installation_uuid', $c->installation_uuid)->update(['last_wall' => $sample['observed_wall']]);

            return true;
        });
        if ($evidence !== null) {
            // After the independent quarantine commit; no credentials or request data.
            Log::warning('local.clock_quarantined', ['installation' => config('local_server.installation'), ...$evidence]);
        }
        abort_unless($ok, 423, 'Reloj local sin confianza; requiere revalidacion autorizada.');
    }

    public function issue(User $owner, User $employee, object $device, array $permissions, int $experimentalSeconds): object
    {
        $this->guard();
        $this->clock();
        abort_unless(PHP_SAPI === 'cli' && $owner->role->is_owner && $owner->is_active && $owner->tenant_id === config('local_server.tenant') && $employee->tenant_id === $owner->tenant_id && $employee->is_active && $employee->canAccessBranch(config('local_server.branch')) && $owner->canAccessBranch(config('local_server.branch')), 403);
        abort_unless($experimentalSeconds >= 60 && $experimentalSeconds <= 3600, 422, 'Vigencia solo experimental60..3600s.');
        abort_unless($device->tenant_id === $owner->tenant_id && (int) $device->branch_id === config('local_server.branch') && $device->installation_uuid === config('local_server.installation') && $device->state === 'claimed', 403);
        $allowed = $employee->role->permissions->pluck('key')->all();
        $permissions = array_values(array_unique($permissions));
        sort($permissions);
        abort_unless($permissions && ! array_diff($permissions, $allowed), 403, 'No se pueden ampliar permisos mediante delegacion.');

        return DB::transaction(function () use ($owner, $employee, $device, $permissions, $experimentalSeconds) {
            User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $key = ['installation_uuid' => config('local_server.installation'), 'user_id' => $employee->id, 'device_link_id' => $device->id];
            abort_if(DB::table('local_identity_grants')->where($key)->exists(), 409, 'Conservar delegacion previa; no renovar ni reactivar implicitamente.');
            $g = (object) [...$key, 'public_id' => (string) Str::uuid(), 'tenant_id' => $owner->tenant_id, 'branch_id' => config('local_server.branch'), 'issuer_id' => $owner->id, 'permissions' => json_encode($permissions), 'credential_stamp' => $this->stamp($employee->fresh()), 'issuer_stamp' => $this->stamp($owner->fresh()), 'revision' => 1, 'issued_at' => now()->format('Y-m-d H:i:s'), 'expires_at' => now()->addSeconds($experimentalSeconds)->format('Y-m-d H:i:s')];
            $g->signature = $this->signature($g);
            $g->id = DB::table('local_identity_grants')->insertGetId((array) $g);
            $this->event($owner->tenant_id, 'issued', $g->public_id, $owner->id);

            return $g;
        });
    }

    public function revoke(User $owner, string $uuid): void
    {
        $this->guard();
        abort_unless(PHP_SAPI === 'cli' && $owner->is_active && $owner->role->is_owner && $owner->tenant_id === config('local_server.tenant'), 403);
        DB::transaction(function () use ($owner, $uuid) {
            $g = DB::table('local_identity_grants')->where('tenant_id', $owner->tenant_id)->where('installation_uuid', config('local_server.installation'))->where('public_id', $uuid)->lockForUpdate()->firstOrFail();
            if ($g->revoked_at) {
                return;
            }
            DB::table('local_identity_grants')->where('id', $g->id)->update(['revoked_at' => now(), 'revision' => $g->revision + 1]);
            $this->event($owner->tenant_id, 'revoked', $uuid, $owner->id);
        });
    }

    // Caller verifies a durable local provisioning receipt under the tenant lock.
    // This is not an HTTP enrollment endpoint or a Cloud entitlement issuer.
    public function installConfirmed(User $owner, array $p): object
    {
        $this->guard();
        $this->clock();
        abort_unless(PHP_SAPI === 'cli' && $owner->is_active && $owner->role->is_owner && $owner->tenant_id === config('local_server.tenant'), 403);
        $key = ['installation_uuid' => config('local_server.installation'), 'tenant_id' => $owner->tenant_id, 'branch_id' => config('local_server.branch'), 'user_id' => $p['user_id'], 'device_link_id' => $p['device_link_id']];
        $old = DB::table('local_identity_grants')->where($key)->lockForUpdate()->first();
        abort_unless(($old?->revision ?? 0) === $p['expected_revision'], 409, 'Existe una revision local mas reciente.');
        $g = (object) [...$key, 'public_id' => $p['grant_uuid'], 'issuer_id' => $owner->id, 'permissions' => json_encode($p['permissions']), 'credential_stamp' => $p['credential_stamp'], 'issuer_stamp' => $p['issuer_stamp'], 'revision' => $p['expected_revision'] + 1, 'issued_at' => $p['issued_at'], 'expires_at' => $p['expires_at'], 'revoked_at' => null];
        $g->signature = $this->signature($g);
        if ($old) {
            DB::table('local_identity_grants')->where('id', $old->id)->update((array) $g);
            $g->id = $old->id;
        } else {
            $g->id = DB::table('local_identity_grants')->insertGetId((array) $g);
        }
        $this->event($owner->tenant_id, $old ? 'reauthorized' : 'confirmed', $g->public_id, $owner->id);

        return $g;
    }

    public function authorize(Request $r): array
    {
        $this->guard();
        $this->clock();
        $u = $r->user();
        abort_unless($u instanceof User && $u->is_active && $u->tenant_id === config('local_server.tenant') && $u->tenant->status === 'active' && $u->canAccessBranch(config('local_server.branch')), 403);
        $device = app(LocalNetwork::class)->device($r->cookie(LocalNetwork::COOKIE));
        abort_unless($device, 403, 'Dispositivo no autorizado.');

        return DB::transaction(function () use ($r, $u, $device) {
            $g = DB::table('local_identity_grants')->where('installation_uuid', config('local_server.installation'))->where('tenant_id', $u->tenant_id)->where('branch_id', config('local_server.branch'))->where('user_id', $u->id)->where('device_link_id', $device->id)->lockForUpdate()->first();
            abort_unless($g, 403, 'No hay autorizacion local para este usuario y dispositivo.');
            abort_if($g->revoked_at || DB::table('local_identity_events')->where('grant_uuid', $g->public_id)->where('kind', 'revoked')->exists(), 403, 'Acceso local revocado.');
            abort_unless(CarbonImmutable::parse($g->expires_at)->isFuture(), 403, 'Autorizacion local vencida.');
            abort_unless($g && ! $g->revoked_at && ! DB::table('local_identity_events')->where('grant_uuid', $g->public_id)->where('kind', 'revoked')->exists() && CarbonImmutable::parse($g->expires_at)->isFuture() && hash_equals($g->signature, $this->signature($g)), 403, 'Delegacion local no disponible o vencida.');
            $issuer = User::where('tenant_id', $u->tenant_id)->find($g->issuer_id);
            abort_unless($issuer && $issuer->is_active && $issuer->role->is_owner && $issuer->canAccessBranch($g->branch_id) && hash_equals($g->issuer_stamp, $this->stamp($issuer)) && hash_equals($g->credential_stamp, $this->stamp($u->fresh())), 403, 'Las credenciales o permisos cambiaron; requiere nueva autorizacion.');
            $hash = app(ScreenSecurity::class)->key($r);
            $session = DB::table('local_identity_sessions')->where('session_hash', $hash)->first();
            if (! $session) {
                DB::table('local_identity_sessions')->insert(['session_hash' => $hash, 'grant_id' => $g->id, 'grant_revision' => $g->revision, 'expires_at' => now()->addMinutes(15)->min(CarbonImmutable::parse($g->expires_at))]);
                $this->event($u->tenant_id, 'session_started', $g->public_id, $u->id);
            } else {
                abort_unless($session->grant_id === $g->id && $session->grant_revision === $g->revision && CarbonImmutable::parse($session->expires_at)->isFuture(), 401, 'La sesion local vencio. Inicia sesion de nuevo.');
            }

            return ['user_id' => $u->id, 'grant' => $g->public_id, 'permissions' => json_decode($g->permissions, true, 512, JSON_THROW_ON_ERROR), 'expires_at' => $g->expires_at, 'cloud_connection' => 'not_checked', 'synchronized' => false];
        });
    }

    // Continue ONLY the personal MFA setup that began in this authorized session.
    // Starting setup changes security_revision, so ordinary business access stays closed.
    public function rememberMfaSetup(Request $r, array $setup): void
    {
        $local = $r->attributes->get('local_identity');
        abort_unless(is_array($local), 403);
        $g = DB::table('local_identity_grants')->where('public_id', $local['grant'])->firstOrFail();
        $session = DB::table('local_identity_sessions')->where('session_hash', app(ScreenSecurity::class)->key($r))->firstOrFail();
        $r->session()->put('local_mfa_setup', ['grant' => $g->public_id, 'revision' => $g->revision, 'session_hash' => $session->session_hash, 'stamp' => $this->stamp($r->user()->fresh()), 'pending_id' => $setup['pending_id'], 'expires_at' => CarbonImmutable::parse($setup['expires_at'])->min(CarbonImmutable::parse($session->expires_at))->min(CarbonImmutable::parse($g->expires_at))->timestamp]);
    }

    public function authorizeMfaSetup(Request $r): array
    {
        $this->clock();
        $c = $r->session()->get('local_mfa_setup', []);
        $u = $r->user()->fresh();
        $device = app(LocalNetwork::class)->device($r->cookie(LocalNetwork::COOKIE));
        abort_unless($u->is_active && $u->tenant_id === config('local_server.tenant') && $u->tenant->status === 'active' && $u->canAccessBranch(config('local_server.branch')) && $device && ! $u->mfa_enabled_at && ($c['expires_at'] ?? 0) > now()->timestamp && ($c['pending_id'] ?? null) === $u->mfa_pending_id && $u->mfa_pending_id === $r->input('pending_id') && hash_equals($c['stamp'] ?? '', $this->stamp($u)) && hash_equals($c['session_hash'] ?? '', app(ScreenSecurity::class)->key($r)), 403, 'La configuracion personal de MFA vencio o cambio.');
        $g = DB::table('local_identity_grants')->where('installation_uuid', config('local_server.installation'))->where('tenant_id', $u->tenant_id)->where('branch_id', config('local_server.branch'))->where('user_id', $u->id)->where('device_link_id', $device->id)->where('public_id', $c['grant'])->first();
        abort_unless($g && ! $g->revoked_at && $g->revision === $c['revision'] && CarbonImmutable::parse($g->expires_at)->isFuture() && hash_equals($g->signature, $this->signature($g)) && ! DB::table('local_identity_events')->where('grant_uuid', $g->public_id)->where('kind', 'revoked')->exists(), 403);
        $issuer = User::where('tenant_id', $u->tenant_id)->find($g->issuer_id);
        abort_unless($issuer && $issuer->is_active && $issuer->role->is_owner && $issuer->canAccessBranch($g->branch_id) && hash_equals($issuer->id === $u->id ? $c['stamp'] : $g->issuer_stamp, $this->stamp($issuer)), 403);
        abort_unless(DB::table('local_identity_sessions')->where('session_hash', $c['session_hash'])->where('grant_id', $g->id)->where('grant_revision', $g->revision)->where('expires_at', '>', now())->exists(), 401);

        return ['user_id' => $u->id, 'grant' => $g->public_id, 'permissions' => [], 'credential_setup_only' => true];
    }
}
