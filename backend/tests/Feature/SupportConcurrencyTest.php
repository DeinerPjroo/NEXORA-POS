<?php

namespace Tests\Feature;

use App\Domains\Cloud\CommercialWebsite;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Models\CloudAuditLog;
use App\Models\CloudLead;
use App\Models\CloudUser;
use App\Models\CloudWebsite;
use App\Models\SupportEvent;
use App\Models\SupportTicket;
use Illuminate\Support\Facades\Crypt;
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

    public function test_commercial_inquiry_race_preserves_one_encrypted_prospect(): void
    {
        $this->requireSql();
        $config = app(CommercialWebsite::class)->defaults();
        $config['legal']['privacy'] = 'PRUEBA SINTETICA DE PRIVACIDAD';
        $config['legal']['data_policy'] = 'PRUEBA SINTETICA DE CONSENTIMIENTO';
        CloudWebsite::create(['id' => 1, 'revision' => 1, 'draft' => $config, 'published' => $config]);
        $token = Crypt::encryptString(json_encode(['purpose' => 'commercial_inquiry', 'at' => time() - 3, 'nonce' => bin2hex(random_bytes(24)), 'policy' => app(CommercialWebsite::class)->policy($config)]));
        $input = ['operation' => 'commercial.inquiry', 'data' => ['request_key' => (string) Str::uuid(), 'token' => $token, 'policy_hash' => app(CommercialWebsite::class)->policy($config), 'name' => 'Cliente de prueba', 'establishment' => 'Restaurante sintetico', 'business_type' => 'restaurant', 'city' => 'Riohacha', 'department' => 'La Guajira', 'email' => 'lead-race@example.test', 'phone' => '3001234567', 'branches' => 1, 'consent' => true]];
        $this->assertSame([true, true], array_column($this->race([$input, $input]), 'accepted'));
        $this->assertDatabaseCount('cloud_leads', 1);
        $this->assertStringNotContainsString('lead-race@example.test', DB::table('cloud_leads')->value('contact'));
        $this->assertDatabaseCount('tenants', 0);
    }

    public function test_commercial_conversion_race_reuses_registration_once(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = CloudUser::create(['name' => 'Cloud owner', 'email' => 'lead-owner-race@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $lead = CloudLead::create(['request_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'fingerprint' => str_repeat('b', 64), 'challenge_hash' => str_repeat('c', 64), 'contact' => ['name' => 'Cliente de prueba', 'establishment' => 'Empresa convertida', 'city' => 'Riohacha', 'department' => 'La Guajira', 'email' => 'lead-contact@example.test', 'phone' => '3001234567', 'message' => 'Prueba'], 'business_type' => 'restaurant', 'branches' => 1, 'policy_hash' => str_repeat('d', 64), 'consented_at' => now(), 'status' => 'qualified']);
        $input = ['operation' => 'cloud.commercial.lead', 'actor_id' => $actor->id, 'resource_id' => $lead->id, 'data' => ['operation_id' => (string) Str::uuid(), 'revision' => 1, 'kind' => 'convert', 'owner_email' => 'converted-race@example.test', 'password' => 'SeguraTemporal123!', 'confirmed' => true, 'reason' => 'Alta explicita confirmada']];
        $this->assertSame([true, true], array_column($this->race([$input, $input]), 'accepted'));
        $this->assertDatabaseCount('tenants', 1);
        $this->assertDatabaseCount('cloud_subscriptions', 0);
        $this->assertNotNull($lead->fresh()->converted_tenant_id);
        $this->assertSame(1, CloudAuditLog::where('action', 'cloud.leads.command')->count());
    }

    public function test_commercial_publication_race_preserves_one_revision_and_exact_receipts(): void
    {
        $this->requireSql();
        $config = app(CommercialWebsite::class)->defaults();
        CloudWebsite::create(['id' => 1, 'revision' => 1, 'draft' => $config]);
        $a = CloudUser::create(['name' => 'Publisher A', 'email' => 'publisher-a@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $b = CloudUser::create(['name' => 'Publisher B', 'email' => 'publisher-b@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $one = ['operation' => 'cloud.commercial.website', 'actor_id' => $a->id, 'data' => ['operation_id' => (string) Str::uuid(), 'revision' => 1, 'kind' => 'publish', 'reason' => 'Publicacion concurrente', 'confirmed' => true]];
        $two = [...$one, 'actor_id' => $b->id, 'data' => [...$one['data'], 'operation_id' => (string) Str::uuid()]];
        $results = $this->race([$one, $two]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $winner = $results[0]['accepted'] ? $one : $two;
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertSame(2, CloudWebsite::findOrFail(1)->revision);
        $this->assertSame(1, CloudAuditLog::where('action', 'cloud.website.command')->count());
        $this->assertDatabaseCount('tenants', 0);
    }
}
