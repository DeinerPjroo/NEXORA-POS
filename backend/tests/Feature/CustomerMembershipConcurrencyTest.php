<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class CustomerMembershipConcurrencyTest extends SqlConcurrencyTestCase
{
    private function work(): array
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Membresias SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'membership-sql@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173');
        $branch = app(TenantContext::class)->run($actor->tenant_id, fn () => Branch::firstOrFail()->id);
        $customer = $this->postJson('/api/v1/customers', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'name' => 'Laura', 'phone' => '3001234567'])->assertCreated()->json('data');
        $programs = [];
        foreach (['A', 'B'] as $code) {
            $programs[] = $this->postJson('/api/v1/membership-programs', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'name' => 'Club '.$code, 'code' => $code, 'is_active' => true, 'reason' => 'Programa autorizado'])->assertCreated()->json('data');
        }

        return compact('actor', 'branch', 'customer', 'programs');
    }

    public function test_concurrent_assignments_and_exact_retries_keep_one_customer_revision_and_history(): void
    {
        $w = $this->work();
        $data = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'expected_timezone' => 'America/Bogota', 'action' => 'enroll', 'membership_program_id' => $w['programs'][0]['id'], 'program_revision' => 1, 'valid_until' => null, 'reason' => 'Asignacion autorizada'];
        $jobs = [['operation' => 'customer.membership', 'actor_id' => $w['actor']->id, 'resource_id' => $w['customer']['id'], 'data' => $data], ['operation' => 'customer.membership', 'actor_id' => $w['actor']->id, 'resource_id' => $w['customer']['id'], 'data' => [...$data, 'idempotency_key' => (string) Str::uuid(), 'membership_program_id' => $w['programs'][1]['id']]]];
        $accepted = array_column($this->race($jobs), 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $winner = $jobs[array_search(true, $accepted, true)];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('customer_memberships', 1);
        $this->assertDatabaseHas('customers', ['id' => $w['customer']['id'], 'revision' => 2]);
        $this->assertDatabaseHas('customer_memberships', ['membership_program_id' => $winner['data']['membership_program_id'], 'customer_revision' => 2]);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_program_archiving_race_never_silently_changes_an_existing_membership(): void
    {
        $w = $this->work();
        $p = $w['programs'][0];
        $jobs = [['operation' => 'membership.program', 'actor_id' => $w['actor']->id, 'resource_id' => $p['id'], 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'name' => 'Archivado', 'is_active' => false, 'reason' => 'Archivar programa']], ['operation' => 'customer.membership', 'actor_id' => $w['actor']->id, 'resource_id' => $w['customer']['id'], 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'expected_timezone' => 'America/Bogota', 'action' => 'enroll', 'membership_program_id' => $p['id'], 'program_revision' => 1, 'valid_until' => null, 'reason' => 'Asignar programa']]];
        $r = $this->race($jobs);
        $this->assertTrue($r[0]['accepted']);
        if ($r[1]['accepted']) {
            $this->getJson('/api/v1/customers/'.$w['customer']['id'].'/memberships')->assertOk()->assertJsonPath('state', 'active')->assertJsonPath('latest.program_snapshot.name', 'Club A');
        } else {
            $this->assertSame(409, $r[1]['status']);
            $this->assertDatabaseCount('customer_memberships', 0);
        }
    }
}
