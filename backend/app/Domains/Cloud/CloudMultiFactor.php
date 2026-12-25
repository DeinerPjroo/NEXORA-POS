<?php

namespace App\Domains\Cloud;

use App\Domains\Identity\Totp;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CloudMultiFactor
{
    public function __construct(private Totp $totp) {}

    public function stamp(CloudUser $u): string
    {
        return hash_hmac('sha256', $u->password, config('app.key'));
    }

    public function state(CloudUser $u): array
    {
        return ['enabled' => $u->mfa_enabled_at !== null, 'revision' => $u->mfa_revision ?? 1, 'recovery_remaining' => count($u->mfa_recovery_hashes ?? [])];
    }

    public function audit(?CloudUser $u, string $event): void
    {
        CloudAuditLog::create(['cloud_user_id' => $u?->id, 'action' => 'cloud.mfa.'.$event, 'context' => [], 'created_at' => now()]);
    }

    private function verify(CloudUser $u, array $d): bool
    {
        if (($d['method'] ?? 'totp') === 'recovery') {
            $hash = hash('sha256', strtoupper(str_replace('-', '', $d['credential'])));
            $codes = $u->mfa_recovery_hashes ?? [];
            foreach ($codes as $i => $stored) {
                if (hash_equals($stored, $hash)) {
                    unset($codes[$i]);
                    $u->mfa_recovery_hashes = array_values($codes);

                    return true;
                }
            }

            return false;
        }
        $step = $this->totp->verify($u->mfa_secret, $d['credential'], $u->mfa_last_step);
        if ($step === false) {
            return false;
        }
        $u->mfa_last_step = $step;

        return true;
    }

    private function codes(CloudUser $u): array
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = implode('-', str_split(strtoupper(bin2hex(random_bytes(16))), 8));
        }
        $u->mfa_recovery_hashes = array_map(fn ($c) => hash('sha256', str_replace('-', '', $c)), $codes);

        return $codes;
    }

    // Caller holds the CloudUser lock and commits this with its sensitive action.
    public function verifySensitive(CloudUser $u, #[\SensitiveParameter] array $data): void
    {
        abort_unless($u->mfa_enabled_at !== null, 403, 'Activa MFA de plataforma antes de continuar.');
        if (! Hash::check($data['current_password'] ?? '', $u->password) || ! $this->verify($u, $data)) {
            throw ValidationException::withMessages(['credential' => 'Contraseña o segundo factor no válidos.']);
        }
        $u->save();
    }

    public function change(Request $r, string $action, array $d): array
    {
        $result = DB::transaction(function () use ($r, $action, $d) {
            $u = CloudUser::lockForUpdate()->findOrFail(Auth::guard('cloud')->id());
            abort_unless($u->is_active && $u->auth_version === $r->session()->get('cloud.auth_version'), 401);
            abort_unless(($u->mfa_revision ?? 1) === (int) $d['revision'], 409, 'La seguridad cambio. Actualiza antes de continuar.');
            if (! Hash::check($d['current_password'], $u->password)) {
                throw ValidationException::withMessages(['current_password' => 'Contrasena incorrecta.']);
            }
            $codes = null;
            if ($action === 'begin') {
                abort_if($u->mfa_enabled_at !== null, 409);
                $u->mfa_pending_secret = $this->totp->secret();
                $u->mfa_pending_id = (string) Str::uuid();
                $u->mfa_pending_expires_at = now()->addMinutes(10);
            } elseif ($action === 'enable') {
                abort_unless(! $u->mfa_enabled_at && $u->mfa_pending_secret && $u->mfa_pending_id === $d['pending_id'] && $u->mfa_pending_expires_at?->isFuture(), 409, 'La configuracion vencio.');
                $step = $this->totp->verify($u->mfa_pending_secret, $d['credential'], null);
                if ($step === false) {
                    throw ValidationException::withMessages(['credential' => 'Codigo incorrecto.']);
                }
                $u->mfa_secret = $u->mfa_pending_secret;
                $u->mfa_last_step = $step;
                $u->mfa_enabled_at = now();
                $codes = $this->codes($u);
                $u->mfa_pending_secret = null;
                $u->mfa_pending_id = null;
                $u->mfa_pending_expires_at = null;
            } else {
                abort_unless($u->mfa_enabled_at !== null, 409);
                if (! $this->verify($u, $d)) {
                    throw ValidationException::withMessages(['credential' => 'Codigo incorrecto o ya utilizado.']);
                }
                if ($action === 'renew') {
                    $codes = $this->codes($u);
                } else {
                    $u->mfa_secret = null;
                    $u->mfa_enabled_at = null;
                    $u->mfa_recovery_hashes = null;
                    $u->mfa_last_step = null;
                }
            }
            $u->mfa_revision++;
            if ($action !== 'begin') {
                $u->auth_version++;
                DB::table('cloud_sessions')->where('user_id', $u->id)->where('id', '!=', $r->session()->getId())->delete();
            }
            $u->save();
            $this->audit($u, $action);

            return [...$this->state($u), 'version' => $u->auth_version, ...($codes ? ['recovery_codes' => $codes] : []), ...($action === 'begin' ? [...$this->totp->provisioning('Cloud:'.$u->email, $u->mfa_pending_secret), 'pending_id' => $u->mfa_pending_id, 'expires_at' => $u->mfa_pending_expires_at] : [])];
        });
        $r->session()->put('cloud.auth_version', $result['version']);
        if ($action !== 'begin') {
            $r->session()->regenerate();
            $r->session()->put('cloud.mfa_verified', $result['version']);
        }
        unset($result['version']);

        return $result;
    }

    public function challenge(Request $r, array $d): CloudUser
    {
        $pending = $r->session()->get('cloud.mfa_pending');
        abort_unless(is_array($pending) && ($pending['expires'] ?? 0) > now()->timestamp && ($pending['attempts'] ?? 0) < 5, 401, 'Reinicia el acceso de plataforma.');
        $pending['attempts']++;
        $r->session()->put('cloud.mfa_pending', $pending);
        $u = DB::transaction(function () use ($pending, $d) {
            $u = CloudUser::lockForUpdate()->find($pending['id']);
            if (! $u || ! $u->is_active || ! in_array($u->role, CloudAccess::ROLES, true) || ! $u->mfa_enabled_at || $u->auth_version !== $pending['version'] || ! hash_equals($this->stamp($u), $pending['stamp'])) {
                return null;
            }
            if (! $this->verify($u, $d)) {
                return null;
            }
            $u->save();
            $this->audit($u, 'challenge');

            return $u;
        });
        if (! $u) {
            $this->audit(null, 'rejected');
            throw ValidationException::withMessages(['credential' => 'Codigo incorrecto o ya utilizado.']);
        }
        $r->session()->forget('cloud.mfa_pending');
        Auth::guard('cloud')->login($u);
        $r->session()->regenerate();
        $r->session()->put('cloud.auth_version', $u->auth_version);
        $r->session()->put('cloud.mfa_verified', $u->auth_version);

        return $u;
    }
}
