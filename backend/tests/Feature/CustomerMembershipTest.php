<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CustomerMembership;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerMembershipTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = $this->company('book@example.test');
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->branch = $this->scope(fn () => Branch::firstOrFail()->id);
    }

    private function company(string $email): User
    {
        return app(RegisterCompany::class)->execute(['company_name' => 'Libreta', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Ana', 'email' => $email, 'password' => 'SeguraNexora123']);
    }

    private function scope(callable $fn): mixed
    {
        return app(TenantContext::class)->run($this->owner->tenant_id, $fn);
    }

    private function key(): array
    {
        return ['idempotency_key' => (string) Str::uuid()];
    }

    private function address(): array
    {
        return ['label' => 'Casa', 'recipient_name' => 'Laura Gómez', 'phone' => '+57 300 1234567', 'address' => 'Calle 10 número 20', 'neighborhood' => 'Centro', 'location_reference' => 'Portería azul', 'instructions' => 'Llamar al llegar'];
    }

    private function payload(): array
    {
        return [...$this->key(), 'branch_id' => $this->branch, 'name' => 'Laura Gómez', 'phone' => '+57 300 1234567', 'initial_address' => $this->address()];
    }

    private function customer(): array
    {
        return $this->postJson('/api/v1/customers', $this->payload())->assertCreated()->json('data');
    }

    private function program(array $extra = []): array
    {
        return $this->postJson('/api/v1/membership-programs', [...$this->key(), 'branch_id' => $this->branch, 'name' => 'Club restaurante', 'code' => 'CLUB', 'is_active' => true, 'reason' => 'Programa autorizado', ...$extra])->assertCreated()->json('data');
    }

    private function enroll(array $customer, array $program, array $extra = []): array
    {
        return [...$this->key(), 'revision' => $customer['revision'], 'expected_timezone' => 'America/Bogota', 'action' => 'enroll', 'membership_program_id' => $program['id'], 'program_revision' => $program['revision'], 'valid_until' => '2030-12-31', 'reason' => 'Asignacion autorizada', ...$extra];
    }

    public function test_memberships_are_real_revisioned_immutable_records_and_program_edits_preserve_snapshots(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05 12:00:00', 'America/Bogota'));
        $c = $this->customer();
        $p = $this->program();
        $url = '/api/v1/customers/'.$c['id'].'/memberships';
        $body = $this->enroll($c, $p);
        $first = $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.customer_revision', 2)->json('data');
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.id', $first['id']);
        $this->putJson('/api/v1/membership-programs/'.$p['id'], [...$this->key(), 'revision' => 1, 'name' => 'Club actualizado', 'is_active' => false, 'reason' => 'Archivo del programa'])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('state', 'active')->assertJsonPath('latest.program_snapshot.name', 'Club restaurante');
        $cancel = [...$this->key(), 'revision' => 2, 'expected_timezone' => 'America/Bogota', 'action' => 'cancel', 'reason' => 'Cancelacion solicitada'];
        $this->postJson($url, $cancel)->assertCreated()->assertJsonPath('data.previous_id', $first['id']);
        $this->postJson($url, $cancel)->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('state', 'cancelled')->assertJsonCount(2, 'data')->assertJsonPath('customer.revision', 3);
        foreach (['sales', 'payments', 'loyalty_entries'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->scope(function () use ($first) {
            $this->expectException(\LogicException::class);
            CustomerMembership::findOrFail($first['id'])->update(['action' => 'cancel']);
        });
    }

    public function test_dates_revisions_archived_programs_and_context_are_checked_before_assigning(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05 12:00:00', 'America/Bogota'));
        $c = $this->customer();
        $p = $this->program();
        $url = '/api/v1/customers/'.$c['id'].'/memberships';
        foreach ([['revision' => 99], ['program_revision' => 99], ['expected_timezone' => 'UTC']] as $extra) {
            $this->postJson($url, $this->enroll($c, $p, $extra))->assertConflict();
        }
        $this->postJson($url, $this->enroll($c, $p, ['valid_until' => '2026-12-04']))->assertUnprocessable();
        $this->postJson($url, $this->enroll($c, $p, ['valid_until' => '2026-12-05']))->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('state', 'active');
        $this->travelTo(Carbon::parse('2026-12-06 00:00:00', 'America/Bogota'));
        $this->getJson($url)->assertOk()->assertJsonPath('state', 'expired');
        $this->postJson($url, $this->enroll($c, $p))->assertConflict();
        $this->putJson('/api/v1/membership-programs/'.$p['id'], [...$this->key(), 'revision' => 1, 'name' => $p['name'], 'is_active' => false, 'reason' => 'Archivar'])->assertOk();
        $this->postJson($url, $this->enroll([...$c, 'revision' => 2], [...$p, 'revision' => 2]))->assertConflict();
    }

    public function test_membership_audit_failure_rolls_back_customer_revision_and_exact_retry(): void
    {
        $c = $this->customer();
        $p = $this->program();
        $url = '/api/v1/customers/'.$c['id'].'/memberships';
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'customer.membership.enroll') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->enroll($c, $p, ['valid_until' => null]);
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('customer_memberships', 0);
        $this->assertDatabaseHas('customers', ['id' => $c['id'], 'revision' => 1]);
        $fail = false;
        $this->postJson($url, $body)->assertCreated();
        $this->postJson($url, $body)->assertCreated();
        $this->assertDatabaseCount('customer_memberships', 1);
        $this->assertDatabaseHas('customers', ['id' => $c['id'], 'revision' => 2]);
    }

    public function test_memberships_and_programs_respect_tenant_branch_and_permissions(): void
    {
        $c = $this->customer();
        $p = $this->program();
        $url = '/api/v1/customers/'.$c['id'].'/memberships';
        $other = $this->company('membership-other@example.test');
        $this->actingAs($other);
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $this->enroll($c, $p))->assertNotFound();
        $this->getJson('/api/v1/membership-programs?branch_id='.$this->branch)->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertNotFound();
        $this->owner->all_branches = true;
        $role = $this->scope(fn () => Role::create(['name' => 'Libreta sin membresias', 'is_owner' => false]));
        $role->permissions()->attach(Permission::where('key', 'customers.view')->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertForbidden();
        $this->postJson($url, $this->enroll($c, $p))->assertForbidden();
    }
}
