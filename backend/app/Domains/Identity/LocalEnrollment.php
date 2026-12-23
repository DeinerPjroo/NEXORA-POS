<?php

namespace App\Domains\Identity;

use App\Domains\Cloud\CompanyAccess;
use App\Domains\Tenancy\TenantContext;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\PasswordByteLength;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

// Local-only assisted credential ceremony. Never issues a business grant or license.
final class LocalEnrollment
{
    private function query()
    {
        return DB::table('local_identity_enrollments')->where('installation_uuid', config('local_server.installation'))->where('tenant_id', config('local_server.tenant'))->where('branch_id', config('local_server.branch'));
    }

    private function device(Request $r): object
    {
        app(LocalIdentity::class)->clock();
        $d = app(LocalNetwork::class)->device($r->cookie(LocalNetwork::COOKIE));
        abort_unless($d, 403, 'Se requiere un dispositivo vinculado vigente.');

        return $d;
    }

    private function user(int $id): User
    {
        $u = User::where('tenant_id', config('local_server.tenant'))->lockForUpdate()->findOrFail($id);
        abort_unless($u->is_active && $u->tenant->status === 'active' && $u->canAccessBranch(config('local_server.branch')), 403);

        return $u;
    }

    private function admin(Request $r): User
    {
        $this->device($r);
        $local = app(LocalIdentity::class)->authorize($r);
        $r->attributes->set('local_identity', $local);
        $u = $this->user($r->user()->id);
        abort_unless($u->role->is_owner && (! $u->mfa_enabled_at || $r->session()->get('mfa_version') === $u->mfa_version), 403);
        abort_if(app(ScreenSecurity::class)->locks($r)->exists(), 423);
        Gate::forUser($u)->authorize('team.credentials');

        return $u;
    }

    private function scoped(callable $f): mixed
    {
        app(LocalIdentity::class)->guard();

        return app(TenantContext::class)->run(config('local_server.tenant'), fn () => DB::transaction(function () use ($f) {
            Tenant::whereKey(config('local_server.tenant'))->lockForUpdate()->firstOrFail();

            return $f();
        }));
    }

    private function event(string $kind, object $e, ?User $actor): void
    {
        Audit::record('local.enrollment.'.$kind, 'Proceso local de acceso de empleado.', $actor, ['enrollment' => $e->id, 'employee_id' => $e->user_id, 'device_link_id' => $e->device_link_id, 'purpose' => $e->purpose, 'installation' => $e->installation_uuid, 'identity_verified' => $actor !== null]);
    }

    private function dto(object $e): array
    {
        return ['id' => $e->id, 'purpose' => $e->purpose, 'state' => in_array($e->state, ['pending', 'approved'], true) && ! CarbonImmutable::parse($e->expires_at)->isFuture() ? 'expired' : $e->state, 'expires_at' => $e->expires_at, 'approved_at' => $e->approved_at, 'completed_at' => $e->completed_at, 'result' => $e->result ? json_decode($e->result, true) : null];
    }

    private function input(array $d, array $rules): array
    {
        abort_if(array_diff(array_keys($d), array_keys($rules)), 422);

        return Validator::make($d, $rules)->validate();
    }

    public function request(Request $r, array $d): array
    {
        $d = $this->input($d, ['id' => 'required|uuid', 'email' => 'required|email|max:190', 'purpose' => 'required|in:enroll,pin,password,device,sessions', 'claim_secret' => 'required|regex:/\A[a-f0-9]{64}\z/']);

        return $this->scoped(function () use ($r, $d) {
            $device = $this->device($r);
            $u = User::where('tenant_id', config('local_server.tenant'))->where('email', mb_strtolower(trim($d['email'])))->first();
            abort_unless($u && ! $u->role->is_owner, 403, 'Solicita asistencia al administrador de esta sucursal.');
            $u = $this->user($u->id);
            $hash = hash('sha256', $d['claim_secret']);
            $e = $this->query()->where('id', $d['id'])->first();
            if ($e) {
                abort_unless($e->user_id === $u->id && $e->device_link_id === $device->id && $e->purpose === $d['purpose'] && hash_equals($e->claim_hash, $hash), 409);

                return $this->dto($e);
            }
            abort_if(DB::table('local_identity_enrollments')->where('id', $d['id'])->exists(), 409);
            CompanyAccess::assertWritable($u->tenant_id);
            abort_if($this->query()->where('device_link_id', $device->id)->whereIn('state', ['pending', 'approved'])->where('expires_at', '>', now())->count() >= 3, 429);
            $row = ['id' => $d['id'], 'installation_uuid' => config('local_server.installation'), 'tenant_id' => $u->tenant_id, 'branch_id' => config('local_server.branch'), 'user_id' => $u->id, 'device_link_id' => $device->id, 'purpose' => $d['purpose'], 'state' => 'pending', 'claim_hash' => $hash, 'credential_stamp' => app(LocalIdentity::class)->stamp($u), 'created_at' => now(), 'expires_at' => now()->addMinutes(5)];
            $this->query()->insert($row);
            $e = $this->query()->where('id', $d['id'])->first();
            $this->event('requested', $e, null);

            return $this->dto($e);
        });
    }

    public function decide(Request $r, array $d): array
    {
        $d = $this->input($d, ['id' => 'required|uuid', 'operation_uuid' => 'required|uuid', 'action' => 'required|in:approve,revoke', 'identity_confirmed' => 'required|accepted', 'current_password' => 'required|string|max:200', 'method' => 'required|in:totp,recovery', 'credential' => 'nullable|string|max:100']);

        return $this->scoped(function () use ($r, $d) {
            $a = $this->admin($r);
            $e = $this->query()->where('id', $d['id'])->lockForUpdate()->first();
            abort_unless($e, 404);
            $u = $this->user($e->user_id);
            app(ManageEmployee::class)->assertTarget($a, $u);
            if ($e->approval_uuid === $d['operation_uuid']) {
                abort_unless($e->actor_id === $a->id && (($d['action'] === 'approve' && in_array($e->state, ['approved', 'completed'], true)) || ($d['action'] === 'revoke' && $e->state === 'revoked')), 409);

                return $this->dto($e);
            }
            CompanyAccess::assertWritable($a->tenant_id);
            abort_unless(Hash::check($d['current_password'], $a->password), 422, 'La contrasena del administrador no es correcta.');
            if ($a->mfa_enabled_at) {
                app(MultiFactor::class)->verifyLocalFactor($a, $d['method'], $d['credential'] ?? '');
            }
            abort_unless(CarbonImmutable::parse($e->expires_at)->isFuture() && in_array($e->state, $d['action'] === 'approve' ? ['pending'] : ['pending', 'approved'], true), 409);
            $device = DB::table('local_network_links')->where('id', $e->device_link_id)->first();
            abort_unless($device && app(LocalNetwork::class)->currentDevice($device) && hash_equals($e->credential_stamp, app(LocalIdentity::class)->stamp($u)), 409);
            $grant = DB::table('local_identity_grants')->where('public_id', $r->attributes->get('local_identity')['grant'])->firstOrFail();
            $this->query()->where('id', $e->id)->update(['state' => $d['action'] === 'approve' ? 'approved' : 'revoked', 'approval_uuid' => $d['operation_uuid'], 'actor_id' => $a->id, 'actor_device_id' => $this->device($r)->id, 'actor_grant_uuid' => $grant->public_id, 'actor_grant_revision' => $grant->revision, 'issuer_stamp' => app(LocalIdentity::class)->stamp($a), 'approved_at' => now()]);
            $e = $this->query()->where('id', $e->id)->first();
            $this->event($e->state, $e, $a);

            return $this->dto($e);
        });
    }

    public function status(Request $r, array $d): array
    {
        $d = $this->input($d, ['id' => 'required|uuid', 'claim_secret' => 'required|regex:/\A[a-f0-9]{64}\z/']);

        return $this->scoped(function () use ($r, $d) {
            $device = $this->device($r);
            $e = $this->query()->where('id', $d['id'])->first();
            abort_unless($e && $e->device_link_id === $device->id && hash_equals($e->claim_hash, hash('sha256', $d['claim_secret'])), 403);

            return $this->dto($e);
        });
    }

    public function complete(Request $r, array $d): array
    {
        $d = $this->input($d, ['id' => 'required|uuid', 'claim_secret' => 'required|regex:/\A[a-f0-9]{64}\z/', 'current_password' => 'nullable|string|max:200', 'password' => ['nullable', 'string', 'max:72', new PasswordByteLength, Password::min(12)->mixedCase()->numbers()], 'pin' => ['nullable', 'regex:/\A[0-9]{6}\z/'], 'method' => 'required|in:totp,recovery', 'credential' => 'nullable|string|max:100']);
        ksort($d);
        $hash = hash_hmac('sha256', json_encode($d, JSON_THROW_ON_ERROR), config('app.key'));

        return $this->scoped(function () use ($r, $d, $hash) {
            $device = $this->device($r);
            $e = $this->query()->where('id', $d['id'])->lockForUpdate()->first();
            abort_unless($e && $e->device_link_id === $device->id && hash_equals($e->claim_hash, hash('sha256', $d['claim_secret'])), 403);
            if ($e->state === 'completed') {
                abort_unless(hash_equals($e->completion_hash, $hash), 409);

                return $this->dto($e);
            }
            abort_unless($e->state === 'approved' && CarbonImmutable::parse($e->expires_at)->isFuture(), 409, 'La solicitud no esta aprobada o vencio.');
            CompanyAccess::assertWritable($e->tenant_id);
            $u = $this->user($e->user_id);
            $a = $this->user($e->actor_id);
            $adminDevice = DB::table('local_network_links')->where('id', $e->actor_device_id)->first();
            abort_unless($adminDevice && app(LocalNetwork::class)->currentDevice($adminDevice), 403);
            $grant = DB::table('local_identity_grants')->where('installation_uuid', $e->installation_uuid)->where('tenant_id', $e->tenant_id)->where('branch_id', $e->branch_id)->where('user_id', $a->id)->where('public_id', $e->actor_grant_uuid)->first();
            abort_unless($grant && ! $grant->revoked_at && $grant->revision === $e->actor_grant_revision && CarbonImmutable::parse($grant->expires_at)->isFuture() && ! DB::table('local_identity_events')->where('grant_uuid', $grant->public_id)->where('kind', 'revoked')->exists(), 403, 'La autorizacion del aprobador cambio.');
            abort_unless($a->role->is_owner && Gate::forUser($a)->allows('team.credentials') && hash_equals($e->issuer_stamp, app(LocalIdentity::class)->stamp($a)) && hash_equals($e->credential_stamp, app(LocalIdentity::class)->stamp($u)), 409);
            app(ManageEmployee::class)->assertTarget($a, $u);
            if ($e->purpose !== 'password') {
                abort_unless(Hash::check($d['current_password'] ?? '', $u->password), 422, 'Se requiere la contrasena personal vigente.');
            }
            if ($u->mfa_enabled_at || $e->purpose === 'password') {
                app(MultiFactor::class)->verifyLocalFactor($u, $d['method'], $d['credential'] ?? '');
            }
            if (in_array($e->purpose, ['enroll', 'password'], true)) {
                abort_unless(! empty($d['password']), 422, 'Configura tu nueva contrasena personal.');
                $u->password = $d['password'];
            } else {
                abort_if(! empty($d['password']), 422);
            }
            if (in_array($e->purpose, ['enroll', 'pin'], true)) {
                abort_unless(! empty($d['pin']), 422, 'Configura tu PIN de seis digitos.');
                $u->pin_hash = Hash::make($d['pin']);
            } else {
                abort_if(! empty($d['pin']), 422);
            }
            $u->security_revision++;
            $u->mfa_version++;
            $u->remember_token = Str::random(60);
            $u->save();
            DB::table('sessions')->where('user_id', $u->id)->delete();
            DB::table('screen_locks')->where('tenant_id', $u->tenant_id)->where('user_id', $u->id)->delete();
            DB::table('password_reset_tokens')->where('email', $u->email)->delete();
            foreach (DB::table('local_identity_grants')->where('installation_uuid', config('local_server.installation'))->where('tenant_id', $u->tenant_id)->where('user_id', $u->id)->whereNull('revoked_at')->lockForUpdate()->get() as $g) {
                DB::table('local_identity_grants')->where('id', $g->id)->update(['revoked_at' => now(), 'revision' => $g->revision + 1]);
                DB::table('local_identity_events')->insert(['installation_uuid' => $g->installation_uuid, 'tenant_id' => $u->tenant_id, 'kind' => 'revoked', 'grant_uuid' => $g->public_id, 'actor_id' => $a->id, 'created_at' => now()]);
            }
            $result = ['credentials_configured' => true, 'reauthorization_required' => true, 'business_access_granted' => false];
            $this->query()->where('id', $e->id)->update(['state' => 'completed', 'completed_at' => now(), 'completion_hash' => $hash, 'result' => json_encode($result)]);
            $this->event('completed', $e, $u);

            return $this->dto($this->query()->where('id', $e->id)->first());
        });
    }

    public function listing(Request $r): array
    {
        return $this->scoped(function () use ($r) {
            $a = $this->admin($r);

            return $this->query()->orderByDesc('created_at')->limit(100)->get()->map(function ($e) use ($a) {
                $u = User::where('tenant_id', config('local_server.tenant'))->findOrFail($e->user_id);
                app(ManageEmployee::class)->assertTarget($a, $u);

                return [...$this->dto($e), 'employee' => $u->name, 'device' => DB::table('local_network_links')->where('id', $e->device_link_id)->value('name')];
            })->all();
        });
    }
}
