<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CouponTest extends TestCase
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

    private function payload(): array
    {
        return [...$this->key(), 'branch_id' => $this->branch, 'code' => 'LOUIS5', 'name' => 'Descuento Louis', 'is_active' => true, 'reason' => 'Campaña autorizada', 'expected_currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'discount_amount' => '5000.00', 'minimum_subtotal' => '30000.00', 'maximum_uses' => 20, 'starts_on' => now('America/Bogota')->toDateString(), 'ends_on' => now('America/Bogota')->addDays(10)->toDateString(), 'channels' => ['dine_in', 'takeaway']];
    }

    public function test_create_retry_archive_preserves_terms_and_never_applies_money(): void
    {
        $p = $this->payload();
        $id = $this->postJson('/api/v1/coupons', $p)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/coupons', $p)->assertCreated()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('coupons', 1);
        $edit = [...$this->key(), 'revision' => 1, 'name' => 'Campaña finalizada', 'is_active' => false, 'reason' => 'Archivar campaña'];
        $this->putJson('/api/v1/coupons/'.$id, $edit)->assertOk()->assertJsonPath('data.revision', 2)->assertJsonPath('data.discount_amount', '5000.0000');
        $this->putJson('/api/v1/coupons/'.$id, $edit)->assertOk();
        $this->getJson('/api/v1/coupons?branch_id='.$this->branch)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/coupons?branch_id='.$this->branch.'&status=all&search=LOUIS5')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/coupons', [...$p, ...$this->key()])->assertUnprocessable();
        $this->putJson('/api/v1/coupons/'.$id, [...$edit, ...$this->key()])->assertConflict();
        $this->putJson('/api/v1/coupons/'.$id, [...$edit, ...$this->key(), 'revision' => 2, 'discount_amount' => '1.00'])->assertUnprocessable();
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_invalid_terms_and_stale_company_context_are_rejected(): void
    {
        foreach (['discount_amount' => '0.00', 'minimum_subtotal' => '5000.00', 'maximum_uses' => 0, 'channels' => [], 'ends_on' => '2000-01-01'] as $field => $value) {
            $this->postJson('/api/v1/coupons', [...$this->payload(), $field => $value])->assertUnprocessable();
        }
        $this->postJson('/api/v1/coupons', [...$this->payload(), 'expected_currency' => 'USD'])->assertConflict();
        $this->postJson('/api/v1/coupons', [...$this->payload(), 'expected_timezone' => 'UTC'])->assertConflict();
        $this->assertDatabaseCount('coupons', 0);
    }

    public function test_tenant_branch_and_permissions_are_enforced_before_replay(): void
    {
        $p = $this->payload();
        $id = $this->postJson('/api/v1/coupons', $p)->assertCreated()->json('data.id');
        $other = $this->company('other-coupon@example.test');
        $otherBranch = app(TenantContext::class)->run($other->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->postJson('/api/v1/coupons', [...$this->payload(), 'branch_id' => $otherBranch])->assertNotFound();
        $this->actingAs($other);
        $this->getJson('/api/v1/coupons?branch_id='.$this->branch)->assertNotFound();
        $this->putJson('/api/v1/coupons/'.$id, [...$this->key(), 'revision' => 1, 'name' => 'Ajeno', 'is_active' => false, 'reason' => 'No autorizado'])->assertNotFound();
        $this->actingAs($this->owner);
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson('/api/v1/coupons?branch_id='.$this->branch)->assertNotFound();
        $this->postJson('/api/v1/coupons', $this->payload())->assertNotFound();
        $this->owner->all_branches = true;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $permission = Permission::where('key', 'coupons.manage')->firstOrFail();
        $this->scope(fn () => $this->owner->role->permissions()->detach($permission->id));
        $this->owner->unsetRelation('role');
        $this->postJson('/api/v1/coupons', $p)->assertForbidden();
        $this->getJson('/api/v1/coupons?branch_id='.$this->branch)->assertOk();
    }

    public function test_audit_failure_rolls_back_creation_and_allows_exact_retry(): void
    {
        $p = $this->payload();
        $fail = true;
        AuditLog::creating(function () use (&$fail) {
            if ($fail) {
                throw new \RuntimeException('Audit unavailable');
            }
        });

        $this->postJson('/api/v1/coupons', $p)->assertStatus(500);
        $this->assertDatabaseCount('coupons', 0);

        $fail = false;
        $this->postJson('/api/v1/coupons', $p)->assertCreated();
        $this->assertDatabaseCount('coupons', 1);
    }
}
