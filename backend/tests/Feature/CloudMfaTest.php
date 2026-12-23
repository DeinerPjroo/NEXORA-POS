<?php

namespace Tests\Feature;

use App\Domains\Identity\Totp;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class CloudMfaTest extends TestCase
{
    public function test_pending_login_rejects_changed_versions_inactive_actor_and_excess_attempts(): void
    {
        $secret = app(Totp::class)->secret();
        $code = strtoupper(bin2hex(random_bytes(16)));
        $u = CloudUser::create(['name' => 'Synthetic guard owner', 'email' => 'mfa-cloud@example.test', 'password' => 'CloudSecure123!', 'role' => 'owner', 'is_active' => true, 'mfa_secret' => $secret, 'mfa_enabled_at' => now(), 'mfa_recovery_hashes' => [hash('sha256', $code)]]);
        $data = ['method' => 'recovery', 'credential' => $code];
        $this->login();
        $u->refresh();
        $u->auth_version++;
        $u->save();
        $this->cloudCall('POST', 'mfa/challenge', $data)->assertUnprocessable();
        $this->login();
        $u->is_active = false;
        $u->save();
        $this->cloudCall('POST', 'mfa/challenge', $data)->assertUnprocessable();
        $u->is_active = true;
        $u->save();
        $this->login();
        for ($i = 0; $i < 5; $i++) {
            $this->cloudCall('POST', 'mfa/challenge', ['method' => 'recovery', 'credential' => 'wrong'])->assertUnprocessable();
        }
        $this->cloudCall('POST', 'mfa/challenge', $data)->assertUnauthorized();
        $this->assertCount(1, $u->fresh()->mfa_recovery_hashes);
        $this->travelBack();
    }

    private array $cookies = [];

    private ?string $csrf = null;

    private function cloudCall(string $method, string $path, array $data = [])
    {
        app('auth')->forgetGuards();
        $r = $this->withCredentials()->withUnencryptedCookies($this->cookies)->json($method, '/api/v1/cloud/'.$path, $data, ['Origin' => 'http://127.0.0.1:5173', ...($this->csrf ? ['X-XSRF-TOKEN' => $this->csrf] : [])]);
        foreach ($r->headers->getCookies() as $c) {
            $this->cookies[$c->getName()] = $c->getValue();
            if ($c->getName() === 'NEXORA-CLOUD-XSRF') {
                $this->csrf = $c->getValue();
            }
        }

        return $r;
    }

    private function login(): void
    {
        $this->travel(61)->seconds();
        $this->cloudCall('GET', 'csrf')->assertNoContent();
        $this->cloudCall('POST', 'login', ['email' => 'mfa-cloud@example.test', 'password' => 'CloudSecure123!'])->assertOk();
    }

    public function test_platform_mfa_setup_challenge_replay_recovery_and_session_versions(): void
    {
        $u = CloudUser::create(['name' => 'Synthetic MFA owner', 'email' => 'mfa-cloud@example.test', 'password' => 'CloudSecure123!', 'role' => 'owner', 'is_active' => true]);
        $this->login();
        $this->cloudCall('GET', 'mfa')->assertOk()->assertJsonPath('enabled', false);
        $this->cloudCall('POST', 'mfa/begin', ['revision' => 1, 'current_password' => 'wrong'])->assertUnprocessable();
        $setup = $this->cloudCall('POST', 'mfa/begin', ['revision' => 1, 'current_password' => 'CloudSecure123!'])->assertOk()->json();
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $setup['qr_image']);
        $this->assertNotSame($setup['secret'], DB::table('cloud_users')->where('id', $u->id)->value('mfa_pending_secret'));
        $this->assertArrayNotHasKey('mfa_pending_secret', $u->fresh()->toArray());
        $proof = ['revision' => 2, 'current_password' => 'CloudSecure123!', 'pending_id' => $setup['pending_id'], 'credential' => (new Google2FA)->oathTotp($setup['secret'], intdiv(now()->timestamp, 30))];
        $enabled = $this->cloudCall('POST', 'mfa/enable', $proof)->assertOk()->assertJsonPath('enabled', true)->json();
        $this->assertCount(8, $enabled['recovery_codes']);
        $this->assertStringNotContainsString($enabled['recovery_codes'][0], DB::table('cloud_users')->where('id', $u->id)->value('mfa_recovery_hashes'));
        $this->cloudCall('GET', 'me')->assertOk();
        $this->cloudCall('POST', 'logout')->assertNoContent();
        $this->login();
        $this->cloudCall('GET', 'me')->assertUnauthorized();
        $this->cloudCall('POST', 'mfa/challenge', ['method' => 'totp', 'credential' => $proof['credential']])->assertUnprocessable();
        $this->travel(31)->seconds();
        $this->cloudCall('POST', 'mfa/challenge', ['method' => 'totp', 'credential' => (new Google2FA)->oathTotp($setup['secret'], intdiv(now()->timestamp, 30))])->assertOk();
        $this->cloudCall('GET', 'me')->assertOk();
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/auth/me', ['Origin' => 'http://127.0.0.1:5173'])->assertUnauthorized();
        $this->cloudCall('POST', 'logout')->assertNoContent();
        $this->login();
        $this->cloudCall('POST', 'mfa/challenge', ['method' => 'recovery', 'credential' => $enabled['recovery_codes'][0]])->assertOk();
        $this->cloudCall('GET', 'mfa')->assertJsonPath('recovery_remaining', 7);
        $this->cloudCall('POST', 'logout')->assertNoContent();
        $this->login();
        $this->cloudCall('POST', 'mfa/challenge', ['method' => 'recovery', 'credential' => $enabled['recovery_codes'][0]])->assertUnprocessable();
        $this->travel(6)->minutes();
        $this->cloudCall('POST', 'mfa/challenge', ['method' => 'recovery', 'credential' => $enabled['recovery_codes'][1]])->assertUnauthorized();
        $this->login();
        $this->cloudCall('POST', 'mfa/challenge', ['method' => 'recovery', 'credential' => $enabled['recovery_codes'][1]])->assertOk();
        $renew = $this->cloudCall('POST', 'mfa/renew', ['revision' => 3, 'current_password' => 'CloudSecure123!', 'method' => 'recovery', 'credential' => $enabled['recovery_codes'][2]])->assertOk()->json();
        $this->assertCount(8, $renew['recovery_codes']);
        $this->cloudCall('POST', 'mfa/disable', ['revision' => 4, 'current_password' => 'CloudSecure123!', 'method' => 'recovery', 'credential' => $enabled['recovery_codes'][3]])->assertUnprocessable();
        $this->cloudCall('POST', 'mfa/disable', ['revision' => 4, 'current_password' => 'CloudSecure123!', 'method' => 'recovery', 'credential' => $renew['recovery_codes'][0]])->assertOk()->assertJsonPath('enabled', false);
        $this->assertSame(0, DB::table('sales')->count());
        $this->assertSame(0, DB::table('users')->count());
        $this->assertGreaterThan(5, CloudAuditLog::where('action', 'like', 'cloud.mfa.%')->count());
        $this->assertStringNotContainsString($setup['secret'], CloudAuditLog::all()->toJson());
        $this->travelBack();
    }
}
