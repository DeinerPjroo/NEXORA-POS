<?php

namespace Tests\Feature;

use App\Domains\Development\IdentitySandbox\ResourceIdentities;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use Illuminate\Support\Facades\DB;
use Tests\SqlConcurrencyTestCase;

final class ResourceIdentityConcurrencyTest extends SqlConcurrencyTestCase
{
    protected function setUp(): void
    {
        if (getenv('NEXORA_IDENTITY_SANDBOX') !== '6-A3') {
            $this->markTestSkipped('Requiere perfil explicito6-A3 en laboratorio3322.');
        }
        parent::setUp();
    }

    public function test_concurrent_assignment_replays_one_map_and_generates_distinct_uuid_pools(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Identity race', 'business_type' => 'restaurant', 'branch_name' => 'Main', 'name' => 'Owner', 'email' => 'identity-race@example.test', 'password' => 'SeguraNexora123']);
        $branch = (int) DB::table('branches')->where('tenant_id', $actor->tenant_id)->value('id');
        $s = app(ResourceIdentities::class);
        $i = $s->installation($actor->tenant_id, $branch, $actor->id, ResourceIdentities::uuid(), ResourceIdentities::uuid());
        $job = ['operation' => 'sandbox.identity.assign', 'tenant_id' => $actor->tenant_id, 'installation_id' => $i->id, 'actor_id' => $actor->id, 'resource_type' => 'branch', 'resource_id' => $branch, 'batch_uuid' => ResourceIdentities::uuid()];
        $results = $this->race([$job, $job]);
        $this->assertTrue($results[0]['accepted']);
        $this->assertTrue($results[1]['accepted']);
        $this->assertSame($results[0]['uuid'], $results[1]['uuid']);
        $this->assertDatabaseCount('identity_origins', 1);
        $this->assertDatabaseCount('identity_resources', 1);
        $this->assertDatabaseCount('identity_assignment_events', 2);
        $pool = [...$results[0]['generated'], ...$results[1]['generated']];
        $this->assertCount(256, array_unique($pool));
        foreach ($pool as $uuid) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
        }
    }
}
