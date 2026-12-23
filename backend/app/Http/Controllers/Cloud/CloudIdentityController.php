<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Cloud\CloudAccess;
use App\Domains\Cloud\CloudMultiFactor;
use App\Http\Controllers\Controller;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use App\Rules\PasswordByteLength;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class CloudIdentityController extends Controller
{
    private const DUMMY_HASH = '$2y$12$yuEADcu1vqzgtzWXmp.fZOIIUk991.SDIKEp6suwiQ8efPOcNyxG.';

    private function dto(CloudUser $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'permissions' => $user->permissions()];
    }

    private function audit(?CloudUser $user, string $action, array $context = []): void
    {
        CloudAuditLog::create(['cloud_user_id' => $user?->id, 'action' => $action, 'context' => $context, 'created_at' => now()]);
    }

    public function login(Request $request, CloudMultiFactor $mfa)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'password' => ['required', 'string', 'max:72', new PasswordByteLength]]);
        $email = mb_strtolower(trim($data['email']));
        $user = DB::transaction(function () use ($data, $email) {
            $user = CloudUser::where('email', $email)->lockForUpdate()->first();
            $valid = Hash::check($data['password'], $user?->password ?? self::DUMMY_HASH);
            if (! $valid || ! $user?->is_active || ! in_array($user->role, CloudAccess::ROLES, true)) {
                return null;
            }
            if (! $user->mfa_enabled_at) {
                $this->audit($user, 'cloud.auth.login', ['role' => $user->role]);
            }

            return $user;
        });
        if (! $user) {
            $this->audit(null, 'cloud.auth.rejected', ['identity_hash' => hash('sha256', $email)]);
            throw ValidationException::withMessages(['email' => 'No se pudo iniciar sesion de plataforma.']);
        }
        if ($user->mfa_enabled_at) {
            Auth::guard('cloud')->logout();
            $request->session()->regenerate();
            $request->session()->forget(['cloud.auth_version', 'cloud.mfa_verified']);
            $request->session()->put('cloud.mfa_pending', ['id' => $user->id, 'version' => $user->auth_version, 'stamp' => $mfa->stamp($user), 'expires' => now()->addMinutes(5)->timestamp, 'attempts' => 0]);
            $mfa->audit($user, 'pending');

            return response()->json(['mfa_required' => true])->header('Cache-Control', 'no-store');
        }
        $request->session()->forget(['cloud.mfa_pending', 'cloud.mfa_verified']);
        Auth::guard('cloud')->login($user);
        $request->session()->regenerate();
        $request->session()->put('cloud.auth_version', $user->auth_version);

        return ['data' => $this->dto($user)];
    }

    public function challenge(Request $request, CloudMultiFactor $mfa)
    {
        $d = $request->validate(['method' => 'required|in:totp,recovery', 'credential' => 'required|string|max:80']);
        $user = $mfa->challenge($request, $d);
        $this->audit($user, 'cloud.auth.login', ['role' => $user->role, 'mfa' => true]);

        return response()->json(['data' => $this->dto($user)])->header('Cache-Control', 'no-store');
    }

    public function me(Request $request)
    {
        return ['data' => $this->dto(Auth::guard('cloud')->user())];
    }

    public function logout(Request $request)
    {
        $this->audit(Auth::guard('cloud')->user(), 'cloud.auth.logout');
        Auth::guard('cloud')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function sessions(Request $request)
    {
        $current = $request->session()->getId();

        return ['data' => DB::table('cloud_sessions')->where('user_id', Auth::guard('cloud')->id())->orderByDesc('last_activity')->limit(100)->get(['id', 'last_activity'])->map(fn ($s) => ['reference' => hash('sha256', $s->id), 'last_activity' => $s->last_activity, 'current' => hash_equals($current, $s->id)])->all(), 'limit' => 100];
    }

    public function revoke(Request $request)
    {
        $data = $request->validate(['reference' => ['required', 'regex:/^[a-f0-9]{64}$/D'], 'reason' => ['required', 'string', 'min:3', 'max:250']]);
        $user = Auth::guard('cloud')->user();
        $current = false;
        DB::transaction(function () use ($request, $data, $user, &$current) {
            CloudUser::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $sessions = DB::table('cloud_sessions')->where('user_id', $user->id)->limit(1001)->get(['id']);
            abort_if($sessions->count() > 1000, 422, 'Demasiadas sesiones para esta operacion.');
            $session = $sessions->first(fn ($s) => hash_equals(hash('sha256', $s->id), $data['reference']));
            abort_unless($session, 404);
            $current = hash_equals($request->session()->getId(), $session->id);
            $this->audit($user, 'cloud.session.revoked', ['reference' => $data['reference'], 'reason' => $data['reason']]);
            DB::table('cloud_sessions')->where('id', $session->id)->where('user_id', $user->id)->delete();
        });
        if ($current) {
            Auth::guard('cloud')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function auditLog(Request $request)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return JsonResource::collection(CloudAuditLog::latest('id')->paginate(20));
    }
}
