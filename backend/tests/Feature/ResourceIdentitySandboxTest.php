<?php

namespace Tests\Feature;

use App\Domains\Development\IdentitySandbox\ResourceCatalog;
use App\Domains\Development\IdentitySandbox\ResourceIdentities;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

final class ResourceIdentitySandboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (getenv('NEXORA_IDENTITY_SANDBOX') !== '6-A3') {
            $this->markTestSkipped('Requiere perfil explicito6-A3 en laboratorio3322.');
        }
        parent::setUp();
    }

    public function test_studio_parent_scope_and_enterprise_wide_null_branch_are_respected(): void
    {
        [$a,$b,$s,$i] = $this->work();
        $batch = ResourceIdentities::uuid();
        $extra = DB::table('branches')->insertGetId(['tenant_id' => $a->tenant_id, 'name' => 'Other', 'code' => 'STUDIO', 'is_active' => true]);
        $versions = [];
        foreach (['pos' => null, 'kitchen' => $extra] as $surface => $branch) {
            $layout = DB::table('studio_layouts')->insertGetId(['tenant_id' => $a->tenant_id, 'surface' => $surface, 'branch_id' => $branch, 'draft' => '{}', 'updated_by' => $a->id]);
            $versions[$surface] = DB::table('studio_layout_versions')->insertGetId(['tenant_id' => $a->tenant_id, 'studio_layout_id' => $layout, 'revision' => 1, 'kind' => 'draft', 'configuration' => '{}', 'actor_id' => $a->id, 'created_at' => now()]);
        }
        $page = $s->backfill($a->tenant_id, $i->id, $a->id, 'studio_version', $batch);
        $this->assertSame(1, $page['processed']);
        $this->assertSame('enterprise', DB::table('identity_resources')->value('authority'));
        $this->assertNull(DB::table('identity_resources')->value('branch_id'));
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $a->id, 'studio_version', (string) $versions['kitchen'], $batch));
        $other = $s->installation($a->tenant_id, $extra, $a->id, ResourceIdentities::uuid(), ResourceIdentities::uuid());
        $uuid = $s->assign($a->tenant_id, $other->id, $a->id, 'studio_version', (string) $versions['kitchen'], $batch);
        $this->assertSame((string) $versions['kitchen'], $s->resolve($a->tenant_id, $other->id, $a->id, 'studio_version', $uuid));
        $this->assertSame($extra, (int) DB::table('identity_resources')->where('uuid', $uuid)->value('branch_id'));
    }

    private function work(): array
    {
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Sandbox', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Owner', 'email' => ResourceIdentities::uuid().'@example.test', 'password' => 'SeguraNexora123']);
        $branch = (int) DB::table('branches')->where('tenant_id', $actor->tenant_id)->value('id');
        $service = app(ResourceIdentities::class);
        $installation = $service->installation($actor->tenant_id, $branch, $actor->id, ResourceIdentities::uuid(), ResourceIdentities::uuid());

        return [$actor, $branch, $service, $installation];
    }

    private function rejects(callable $work): void
    {
        try {
            $work();
            $this->fail('Debio rechazar contexto inconsistente.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_assignment_replay_existing_uuid_api_and_source_rows_are_preserved(): void
    {
        [$actor,$branch,$s,$i] = $this->work();
        $batch = ResourceIdentities::uuid();
        $before = DB::table('tenants')->where('id', $actor->tenant_id)->first();
        $uuid = $s->assign($actor->tenant_id, $i->id, $actor->id, 'tenant', (string) $actor->tenant_id, $batch);
        $this->assertSame($before->public_id, $uuid);
        $this->assertSame($uuid, $s->assign($actor->tenant_id, $i->id, $actor->id, 'tenant', (string) $actor->tenant_id, $batch));
        $this->assertSame(1, DB::table('identity_resources')->count());
        $this->assertSame(2, DB::table('identity_assignment_events')->count());
        $this->assertEquals($before, DB::table('tenants')->where('id', $actor->tenant_id)->first());
        $this->assertSame((string) $actor->tenant_id, $s->resolve($actor->tenant_id, $i->id, $actor->id, 'tenant', $uuid));
        $this->actingAs($actor)->withHeader('Origin', 'http://127.0.0.1:5173')->getJson('/api/v1/auth/me')->assertOk();
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('users', 'resource_uuid'));
        $this->rejects(fn () => $s->assign($actor->tenant_id, $i->id, $actor->id, 'tenant', (string) $actor->tenant_id, $batch, ResourceIdentities::uuid()));
        $this->rejects(fn () => $s->installation($actor->tenant_id, $branch, $actor->id, $i->uuid, ResourceIdentities::uuid()));
        DB::table('tenants')->where('id', $actor->tenant_id)->update(['public_id' => ResourceIdentities::uuid()]);
        $this->rejects(fn () => $s->resolve($actor->tenant_id, $i->id, $actor->id, 'tenant', $uuid));
    }

    public function test_origins_disambiguate_same_internal_id_and_explicit_replica_reuses_global_identity(): void
    {
        [$a,$b,$s,$one] = $this->work();
        $batch = ResourceIdentities::uuid();
        $category = app(TenantContext::class)->run($a->tenant_id, fn () => Category::create(['name' => 'Same internal ID', 'color' => '#1769CB']));
        $two = $s->installation($a->tenant_id, $b, $a->id, ResourceIdentities::uuid(), ResourceIdentities::uuid());
        $x = $s->assign($a->tenant_id, $one->id, $a->id, 'category', (string) $category->id, $batch);
        $y = $s->assign($a->tenant_id, $two->id, $a->id, 'category', (string) $category->id, $batch);
        $this->assertNotSame($x, $y);
        $this->assertSame((string) $category->id, $s->resolve($a->tenant_id, $one->id, $a->id, 'category', $x));
        $this->assertNull($s->resolve($a->tenant_id, $two->id, $a->id, 'category', $x));
        $replica = $s->installation($a->tenant_id, $b, $a->id, ResourceIdentities::uuid(), ResourceIdentities::uuid(), 'replica');
        $this->assertSame($x, $s->assign($a->tenant_id, $replica->id, $a->id, 'category', (string) $category->id, $batch, $x));
        $this->assertSame($x, $s->assign($a->tenant_id, $replica->id, $a->id, 'category', (string) $category->id, $batch, $x));
        $this->assertSame(2, DB::table('identity_resources')->count());
        $this->assertSame(3, DB::table('identity_origins')->count());
        $this->rejects(fn () => $s->assign($a->tenant_id, $two->id, $a->id, 'category', (string) $category->id, $batch, $x));
    }

    public function test_tenant_branch_roles_and_invalid_identifiers_are_rejected(): void
    {
        [$a,$b,$s,$i] = $this->work();
        [$other,$otherBranch] = $this->work();
        $batch = ResourceIdentities::uuid();
        $this->rejects(fn () => $s->assign($other->tenant_id, $i->id, $other->id, 'user', (string) $a->id, $batch));
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $other->id, 'user', (string) $a->id, $batch));
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $a->id, 'branch', (string) $otherBranch, $batch));
        $extra = DB::table('branches')->insertGetId(['tenant_id' => $a->tenant_id, 'name' => 'Other', 'code' => 'OTHER', 'is_active' => true]);
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $a->id, 'branch', (string) $extra, $batch));
        $branchUuid = $s->assign($a->tenant_id, $i->id, $a->id, 'branch', (string) $b, $batch);
        $extraInstallation = $s->installation($a->tenant_id, $extra, $a->id, ResourceIdentities::uuid(), ResourceIdentities::uuid());
        $this->rejects(fn () => $s->assign($a->tenant_id, $extraInstallation->id, $a->id, 'branch', (string) $extra, $batch, $branchUuid));
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $a->id, 'user', '18446744073709551616', $batch));
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $a->id, 'users; DROP TABLE users', '1', $batch));
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $a->id, 'user', (string) $a->id, strtoupper($batch)));
        $previous = getenv('NEXORA_IDENTITY_SANDBOX');
        putenv('NEXORA_IDENTITY_SANDBOX=');
        try {
            $this->rejects(fn () => $s->resolve($a->tenant_id, $i->id, $a->id, 'user', ResourceIdentities::uuid()));
        } finally {
            putenv('NEXORA_IDENTITY_SANDBOX='.$previous);
        }
        $this->assertDatabaseCount('identity_origins', 1);
    }

    public function test_database_unique_and_composite_foreign_keys_prevent_cross_tenant_origin_links(): void
    {
        [$a,$b,$s,$i] = $this->work();
        [$other,$otherBranch,$otherService,$otherInstallation] = $this->work();
        $batch = ResourceIdentities::uuid();
        $uuid = $s->assign($a->tenant_id, $i->id, $a->id, 'branch', (string) $b, $batch);
        $row = (array) DB::table('identity_origins')->first();
        unset($row['id']);
        foreach ([$row, [...$row, 'tenant_id' => $other->tenant_id, 'installation_id' => $otherInstallation->id, 'local_id' => $otherBranch], [...$row, 'resource_type' => 'payment']] as $invalid) {
            try {
                DB::table('identity_origins')->insert($invalid);
                $this->fail('Constraint should reject invalid map');
            } catch (QueryException $e) {
                $this->assertContains((int) $e->errorInfo[1], [1062, 1452]);
            }
        }
        $this->assertSame($uuid, DB::table('identity_resources')->value('uuid'));
        $this->assertDatabaseCount('identity_origins', 1);
    }

    public function test_identifier_roles_and_current_owner_authorization_remain_separate(): void
    {
        [$a,$b,$s,$i] = $this->work();
        $batch = ResourceIdentities::uuid();
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $a->id, 'tenant', (string) $a->tenant_id, $i->uuid));
        $tenantUuid = DB::table('tenants')->where('id', $a->tenant_id)->value('public_id');
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $a->id, 'tenant', (string) $a->tenant_id, $tenantUuid));
        $uuid = $s->assign($a->tenant_id, $i->id, $a->id, 'branch', (string) $b, $batch);
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $a->id, 'branch', (string) $b, $uuid));
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $a->id, 'user', (string) $a->id, $batch, ResourceIdentities::uuid()));
        DB::table('users')->where('id', $a->id)->update(['is_active' => false]);
        $this->rejects(fn () => $s->resolve($a->tenant_id, $i->id, $a->id, 'branch', $uuid));
        DB::table('users')->where('id', $a->id)->update(['is_active' => true, 'role_id' => DB::table('roles')->where('tenant_id', $a->tenant_id)->where('is_owner', false)->value('id')]);
        $this->rejects(fn () => $s->assign($a->tenant_id, $i->id, $a->id, 'user', (string) $a->id, $batch));
        $this->assertDatabaseCount('identity_origins', 1);
    }

    public function test_backfill_is_bounded_resumable_and_atomic_without_operational_mutations(): void
    {
        [$a,$b,$s,$i] = $this->work();
        $batch = ResourceIdentities::uuid();
        app(TenantContext::class)->run($a->tenant_id, function () {
            foreach (range(1, 5) as $n) {
                Category::create(['name' => 'Category'.$n, 'color' => '#1769CB']);
            }
        });
        $original = DB::table('categories')->orderBy('id')->get()->toJson();
        $first = $s->backfill($a->tenant_id, $i->id, $a->id, 'category', $batch, '0', 2);
        $this->assertSame(2, $first['processed']);
        $assigned = DB::table('identity_origins')->orderBy('id')->get()->toJson();
        DB::beginTransaction();
        $s->backfill($a->tenant_id, $i->id, $a->id, 'category', $batch, $first['after'], 2);
        DB::rollBack();
        $this->assertSame($assigned, DB::table('identity_origins')->orderBy('id')->get()->toJson());
        $s->backfill($a->tenant_id, $i->id, $a->id, 'category', $batch, $first['after'], 100);
        $all = DB::table('identity_origins')->orderBy('id')->get()->toJson();
        $events = DB::table('identity_assignment_events')->count();
        $s->backfill($a->tenant_id, $i->id, $a->id, 'category', $batch);
        $this->assertSame($all, DB::table('identity_origins')->orderBy('id')->get()->toJson());
        $this->assertSame($events, DB::table('identity_assignment_events')->count());
        $this->assertSame($original, DB::table('categories')->orderBy('id')->get()->toJson());
        $this->assertSame(5, DB::table('identity_resources')->count());
        $this->assertGreaterThan(40, count(ResourceCatalog::RESOURCES));
    }
}
