<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use App\Models\SupportEvent;
use App\Models\SupportTicket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

final class SupportConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_support_parallel_replies_and_exact_replay_do_not_duplicate_messages(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Support SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Owner', 'email' => 'support-race@example.test', 'password' => 'SeguraNexora123!']);
        $ticket = SupportTicket::create(['public_id' => (string) Str::uuid(), 'tenant_id' => $owner->tenant_id, 'branch_id' => DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id'), 'requested_by' => $owner->id, 'subject' => 'Caso concurrente', 'category' => 'technical', 'priority' => 'normal', 'status' => 'open', 'revision' => 1]);
        SupportEvent::create(['tenant_id' => $owner->tenant_id, 'ticket_id' => $ticket->id, 'revision' => 1, 'kind' => 'opened', 'body' => 'Solicitud inicial', 'status' => 'open', 'user_id' => $owner->id, 'created_at' => now()]);
        $a = CloudUser::create(['name' => 'Support A', 'email' => 'support-a@example.test', 'password' => 'SeguraNexora123!', 'role' => 'operator', 'is_active' => true]);
        $b = CloudUser::create(['name' => 'Support B', 'email' => 'support-b@example.test', 'password' => 'SeguraNexora123!', 'role' => 'operator', 'is_active' => true]);
        $first = ['operation' => 'cloud.support.write', 'actor_id' => $a->id, 'resource_id' => $ticket->id, 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'kind' => 'reply', 'body' => 'Respuesta concurrente A']];
        $second = [...$first, 'actor_id' => $b->id, 'data' => [...$first['data'], 'idempotency_key' => (string) Str::uuid(), 'body' => 'Respuesta concurrente B']];
        $results = $this->race([$first, $second]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $winner = $results[0]['accepted'] ? $first : $second;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('support_events', 2);
        $this->assertSame(2, $ticket->fresh()->revision);
        $this->assertNotNull($ticket->fresh()->first_response_at);
        $this->assertSame(1, CloudAuditLog::where('action', 'cloud.support.write')->count());
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_support_authorizations_compete_and_replay_under_the_same_tenant_lock(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Support grants SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Owner', 'email' => 'support-grant-race@example.test', 'password' => 'SeguraNexora123!']);
        $tech = CloudUser::create(['name' => 'Support', 'email' => 'grant-race@example.test', 'password' => 'SeguraNexora123!', 'role' => 'operator', 'is_active' => true]);
        $ticket = SupportTicket::create(['public_id' => (string) Str::uuid(), 'tenant_id' => $owner->tenant_id, 'branch_id' => DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id'), 'requested_by' => $owner->id, 'assigned_to' => $tech->id, 'subject' => 'Autorizacion concurrente', 'category' => 'technical', 'priority' => 'normal', 'status' => 'open', 'revision' => 1]);
        $first = ['operation' => 'support.authorization', 'actor_id' => $owner->id, 'resource_id' => $ticket->id, 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'kind' => 'grant', 'minutes' => 15, 'reason' => 'Diagnostico limitado A']];
        $second = [...$first, 'data' => [...$first['data'], 'idempotency_key' => (string) Str::uuid(), 'reason' => 'Diagnostico limitado B']];
        $results = $this->race([$first, $second]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $winner = $results[0]['accepted'] ? $first : $second;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertDatabaseCount('support_authorizations', 1);
        $this->assertDatabaseCount('support_events', 1);
        $this->assertSame(2, $ticket->fresh()->revision);
        $this->assertDatabaseCount('payments', 0);
    }
}
