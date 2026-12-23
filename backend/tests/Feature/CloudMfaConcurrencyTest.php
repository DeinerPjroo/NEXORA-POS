<?php

namespace Tests\Feature;

use App\Domains\Cloud\CloudMultiFactor;
use App\Domains\Identity\Totp;
use App\Models\CloudUser;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\SqlConcurrencyTestCase;

final class CloudMfaConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_recovery_and_totp_are_consumed_once_across_processes(): void
    {
        $this->requireSql();
        $secret = app(Totp::class)->secret();
        $code = strtoupper(bin2hex(random_bytes(16)));
        $u = CloudUser::create(['name' => 'Synthetic Cloud race', 'email' => 'cloud-race@example.test', 'password' => 'CloudStrong123!', 'role' => 'owner', 'is_active' => true, 'mfa_secret' => $secret, 'mfa_enabled_at' => now(), 'mfa_recovery_hashes' => [hash('sha256', $code)]]);
        $u->refresh();
        foreach (['recovery', 'totp'] as $method) {
            $credential = $method === 'recovery' ? $code : (new Google2FA)->oathTotp($secret, intdiv(now()->timestamp, 30));
            $input = ['operation' => 'cloud.mfa.challenge', 'pending' => ['id' => $u->id, 'version' => $u->auth_version, 'stamp' => app(CloudMultiFactor::class)->stamp($u), 'expires' => now()->addMinutes(5)->timestamp, 'attempts' => 0], 'data' => ['method' => $method, 'credential' => $credential]];
            $accepted = array_column($this->race([$input, $input]), 'accepted');
            sort($accepted);
            $this->assertSame([false, true], $accepted);
        }
        $this->assertSame([], $u->fresh()->mfa_recovery_hashes);
        $this->assertSame(2, DB::table('cloud_audit_logs')->where('action', 'cloud.mfa.challenge')->count());
        $this->assertSame(0, DB::table('audit_logs')->count());
    }
}
