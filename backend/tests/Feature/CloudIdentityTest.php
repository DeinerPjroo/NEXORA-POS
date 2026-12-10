<?php

namespace Tests\Feature;

use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class CloudIdentityTest extends TestCase
{
    use RefreshDatabase;

    private array $cookies = [];

    private ?string $csrf = null;

    private function capture($response): void
    {
        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = $cookie->getValue();
            if ($cookie->getName() === 'NEXORA-CLOUD-XSRF') {
                $this->csrf = $cookie->getValue();
            }
        }
    }

    private function sendCloud(string $method, string $path, array $data = [])
    {
        $response = $this->withCredentials()->withUnencryptedCookies($this->cookies)->json($method, '/api/v1/cloud/'.$path, $data, ['Origin' => 'http://127.0.0.1:5173', ...($this->csrf ? ['X-XSRF-TOKEN' => $this->csrf] : [])]);
        $this->capture($response);

        return $response;
    }

    private function user(string $role = 'owner'): CloudUser
    {
        return CloudUser::create(['name' => 'Cloud account', 'email' => 'cloud@example.test', 'password' => 'CloudSegura123!', 'role' => $role, 'is_active' => true]);
    }

    private function login(): void
    {
        $this->sendCloud('GET', 'csrf')->assertNoContent();
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!'])->assertOk();
    }

    public function test_cloud_session_cookie_csrf_roles_and_logout_are_independent_of_restaurant_identity(): void
    {
        config(['session.driver' => 'database']);
        $this->user();
        $password = 'Restaurante123!';
        $registered = $this->withHeader('Origin', 'http://127.0.0.1:5173')->postJson('/api/v1/auth/register', ['company_name' => 'Restaurant', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Owner restaurante', 'email' => 'owner@example.test', 'password' => $password, 'password_confirmation' => $password])->assertCreated();
        $this->capture($registered);
        $this->sendCloud('GET', 'me')->assertUnauthorized();
        $this->login();
        $this->sendCloud('GET', 'me')->assertOk()->assertJsonPath('data.role', 'owner')->assertJsonMissingPath('data.password');
        $business = $this->withUnencryptedCookies($this->cookies)->getJson('/api/v1/auth/me', ['Origin' => 'http://127.0.0.1:5173'])->assertOk();
        $this->assertSame('Owner restaurante', $business->json('user.name'));
        $this->sendCloud('POST', 'logout')->assertNoContent();
        $this->sendCloud('GET', 'me')->assertUnauthorized();
        $this->withUnencryptedCookies($this->cookies)->getJson('/api/v1/auth/me', ['Origin' => 'http://127.0.0.1:5173'])->assertOk();
        $this->assertDatabaseCount('cloud_users', 1);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame('sanctum', config('auth.defaults.guard'));
        $this->assertSame('sessions', config('session.table'));
    }

    public function test_cloud_rejects_missing_csrf_and_failed_credentials_and_role_forgery(): void
    {
        $this->user('operator');
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!'])->assertStatus(419);
        $this->sendCloud('GET', 'csrf')->assertNoContent();
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'wrong'])->assertUnprocessable();
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!', 'role' => 'owner', 'tenant_id' => 1])->assertOk()->assertJsonPath('data.role', 'operator');
        $this->sendCloud('GET', 'audit')->assertForbidden();
        $this->assertDatabaseHas('cloud_audit_logs', ['action' => 'cloud.authorization.denied']);
        $this->withUnencryptedCookies($this->cookies)->getJson('/api/v1/auth/me', ['Origin' => 'http://127.0.0.1:5173'])->assertUnauthorized();
    }

    public function test_cloud_sessions_expose_only_hashes_and_current_revocation_does_not_leave_access(): void
    {
        $this->user();
        $this->login();
        $this->sendCloud('GET', 'audit')->assertOk()->assertJsonPath('meta.per_page', 20)->assertJsonPath('data.0.action', 'cloud.auth.login');
        $sessions = $this->sendCloud('GET', 'sessions')->assertOk()->json('data');
        $this->assertCount(1, $sessions);
        $this->assertTrue($sessions[0]['current']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $sessions[0]['reference']);
        $this->sendCloud('DELETE', 'sessions', ['reference' => str_repeat('a', 64), 'reason' => 'No es propia'])->assertNotFound();
        $this->sendCloud('DELETE', 'sessions', ['reference' => $sessions[0]['reference'], 'reason' => 'Salida de este dispositivo'])->assertNoContent();
        $this->sendCloud('GET', 'me')->assertUnauthorized();
    }

    public function test_cloud_audit_failure_prevents_login_and_auth_version_revokes_existing_access(): void
    {
        $user = $this->user();
        $this->sendCloud('GET', 'csrf');
        $fail = true;
        CloudAuditLog::creating(function ($row) use (&$fail) {
            if ($fail && $row->action === 'cloud.auth.login') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!'])->assertServerError();
        $fail = false;
        $this->sendCloud('GET', 'me')->assertUnauthorized();
        $this->login();
        $user->increment('auth_version');
        $this->sendCloud('GET', 'me')->assertUnauthorized();
    }

    public function test_cloud_login_is_rate_limited_and_inactive_accounts_cannot_sign_in(): void
    {
        $user = $this->user();
        $user->update(['is_active' => false]);
        $this->sendCloud('GET', 'csrf');
        for ($i = 0; $i < 5; $i++) {
            $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!'])->assertUnprocessable();
        }
        $this->sendCloud('POST', 'login', ['email' => 'cloud@example.test', 'password' => 'CloudSegura123!'])->assertStatus(429);
        $this->sendCloud('GET', 'me')->assertUnauthorized();
    }

    public function test_cloud_bootstrap_command_hashes_password_without_elevating_tenant_users(): void
    {
        $this->artisan('cloud:create-owner', ['email' => 'bootstrap@example.test', '--name' => 'Propietario Cloud'])->expectsQuestion('Contrasena nueva de plataforma', 'BootstrapSegura123!')->expectsQuestion('Repite la contrasena', 'BootstrapSegura123!')->assertSuccessful();
        $user = CloudUser::where('email', 'bootstrap@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('BootstrapSegura123!', $user->password));
        $this->assertSame('owner', $user->role);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseHas('cloud_audit_logs', ['action' => 'cloud.owner.bootstrapped']);
    }
}
