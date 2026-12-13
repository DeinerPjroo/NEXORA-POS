<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Sales\PaymentsChanged;
use App\Domains\Sales\PaymentsRealtime;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\PaymentVerificationRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PaymentsRealtimeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = app(RegisterCompany::class)->execute(['company_name' => 'Kitchen realtime', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Chef', 'email' => 'realtime@example.test', 'password' => 'SeguraNexora123']);
        $this->branch = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Branch::firstOrFail()->id);
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'test-key', 'broadcasting.connections.reverb.secret' => 'test-secret', 'broadcasting.connections.reverb.app_id' => 'test-app', 'broadcasting.connections.reverb.options.host' => '127.0.0.1']);
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->withSession([]);
        $this->withCredentials();
        $this->withCookie(config('session.cookie'), $this->app['session']->driver()->getId());
    }

    private function subscribe(int $tenant, int $branch)
    {
        return $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => "private-payments.$tenant.$branch"]);
    }

    public function test_payments_channel_is_scoped_and_exposes_only_refresh_configuration(): void
    {
        $channel = 'private-payments.'.$this->owner->tenant_id.'.'.$this->branch;
        $this->getJson('/api/v1/payments/realtime?branch_id='.$this->branch)->assertOk()->assertJsonPath('channel', substr($channel, 8))->assertJsonMissing(['secret' => 'test-secret']);
        $response = $this->subscribe($this->owner->tenant_id, $this->branch)->assertOk();
        $this->assertSame('test-key:'.hash_hmac('sha256', '123.456:'.$channel, 'test-secret'), $response->json('auth'));
        $this->subscribe($this->owner->tenant_id + 1, $this->branch)->assertForbidden();
        $this->subscribe($this->owner->tenant_id, 999999)->assertForbidden();
        $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => $channel.'.evidence'])->assertUnprocessable();
        $event = new PaymentsChanged($this->owner->tenant_id, $this->branch);
        $this->assertSame(['refresh' => true], $event->broadcastWith());
        $this->assertSame($channel, (string) $event->broadcastOn()[0]);
        config(['broadcasting.default' => 'null']);
        $this->getJson('/api/v1/payments/realtime?branch_id='.$this->branch)->assertExactJson(['enabled' => false]);
    }

    public function test_payments_realtime_denies_unassigned_or_locked_employee_and_allows_review_only_role(): void
    {
        $employee = app(TenantContext::class)->run($this->owner->tenant_id, function () {
            $role = Role::create(['name' => 'Solo revision', 'is_owner' => false]);
            $role->permissions()->attach(Permission::where('key', 'payments.verification.view')->firstOrFail()->id, ['tenant_id' => $this->owner->tenant_id]);

            return User::factory()->create(['role_id' => $role->id, 'all_branches' => false, 'password' => $this->owner->password]);
        });
        Auth::forgetGuards();
        $this->actingAs($employee, 'web');
        $this->subscribe($this->owner->tenant_id, $this->branch)->assertForbidden();
        DB::table('employee_branches')->insert(['tenant_id' => $this->owner->tenant_id, 'user_id' => $employee->id, 'branch_id' => $this->branch]);
        $this->subscribe($this->owner->tenant_id, $this->branch)->assertOk();
        $this->getJson('/api/v1/operations/context')->assertOk()->assertJsonCount(1, 'branches');
        $this->postJson('/api/v1/auth/screen/lock')->assertOk();
        $this->subscribe($this->owner->tenant_id, $this->branch)->assertStatus(423);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_payments_refresh_coalesces_after_commit_and_never_emits_for_rollback(): void
    {
        Event::fake([PaymentsChanged::class]);
        $model = new PaymentVerificationRequest;
        $model->forceFill(['tenant_id' => $this->owner->tenant_id, 'branch_id' => $this->branch]);
        DB::beginTransaction();
        PaymentsRealtime::changed($model);
        DB::rollBack();
        Event::assertNotDispatched(PaymentsChanged::class);
        DB::transaction(function () use ($model) {
            PaymentsRealtime::changed($model);
            PaymentsRealtime::changed($model);
            Event::assertNotDispatched(PaymentsChanged::class);
        });
        Event::assertDispatchedTimes(PaymentsChanged::class,1);
    }
}
