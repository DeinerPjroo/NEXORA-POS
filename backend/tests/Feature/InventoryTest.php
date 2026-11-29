<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\InventoryMovement;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private $owner;

    private int $branch;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = app(RegisterCompany::class)->execute(['company_name' => 'Inventario', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'inventory@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->branch = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->item = $this->postJson('/api/v1/inventory/items', [...$this->key(), 'name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->assertCreated()->json('data.id');
    }

    private function key(): array
    {
        return ['idempotency_key' => (string) Str::uuid()];
    }

    private function move(array $overrides = []): array
    {
        return [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'expected_quantity' => '0', 'quantity' => '1.2500', 'direction' => 'in', 'reason' => 'Ingreso fisico confirmado', ...$overrides];
    }

    private function url(): string
    {
        return '/api/v1/inventory/items/'.$this->item.'/movements';
    }

    public function test_entry_exit_replay_kardex_and_nonnegative_decimal_stock(): void
    {
        $body = $this->move();
        $this->postJson($this->url(), $body)->assertOk()->assertJsonPath('data.after_quantity', '1.2500');
        $this->postJson($this->url(), $body)->assertOk();
        $this->postJson($this->url(), $this->move(['revision' => 1, 'expected_quantity' => '1.25', 'quantity' => '0.25', 'direction' => 'out']))->assertOk()->assertJsonPath('data.after_quantity', '1.0000');
        $this->postJson($this->url(), $this->move(['revision' => 2, 'expected_quantity' => '1', 'quantity' => '1.0001', 'direction' => 'out']))->assertUnprocessable();
        $this->getJson('/api/v1/inventory?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.quantity', '1.0000')->assertJsonPath('data.0.revision', 2);
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.before_quantity', '1.2500');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_revision_validation_and_audit_failure_roll_back_balance_and_uuid(): void
    {
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.movement.recorded') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->move();
        $this->postJson($this->url(), $body)->assertServerError();
        $this->assertDatabaseCount('inventory_balances', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $fail = false;
        $this->postJson($this->url(), $body)->assertOk();
        $this->postJson($this->url(), $this->move())->assertConflict();
        $this->postJson($this->url(), $this->move(['quantity' => '0.00001']))->assertUnprocessable();
        $unit = $this->postJson('/api/v1/inventory/items', [...$this->key(), 'name' => 'Vasos', 'code' => 'VASOS', 'unit' => 'unit'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/inventory/items/'.$unit.'/movements', $this->move(['quantity' => '1.5']))->assertUnprocessable();
        $this->postJson('/api/v1/inventory/items', [...$this->key(), 'name' => 'Otra', 'code' => 'HARINA', 'unit' => 'kg'])->assertConflict();
    }

    public function test_tenant_and_revoked_branch_block_reads_commands_and_replay(): void
    {
        $body = $this->move();
        $this->postJson($this->url(), $body)->assertOk();
        $foreign = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'inventory-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($foreign)->postJson($this->url(), $body)->assertNotFound();
        $this->getJson('/api/v1/inventory?branch_id='.$this->branch)->assertNotFound();
        $this->actingAs($this->owner);
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->postJson($this->url(), $body)->assertNotFound();
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertNotFound();
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_inventory_without_permissions_is_denied_and_movements_are_append_only(): void
    {
        $this->postJson($this->url(), $this->move())->assertOk();
        $user = app(TenantContext::class)->run($this->owner->tenant_id, fn () => User::factory()->create(['role_id' => Role::where('name', 'Repartidor')->firstOrFail()->id, 'all_branches' => true]));
        $this->actingAs($user)->getJson('/api/v1/inventory?branch_id='.$this->branch)->assertForbidden();
        $this->postJson($this->url(), $this->move())->assertForbidden();
        $this->postJson('/api/v1/inventory/items', [...$this->key(), 'name' => 'Otra', 'code' => 'OTRA', 'unit' => 'kg'])->assertForbidden();
        $this->actingAs($this->owner);
        app(TenantContext::class)->run($this->owner->tenant_id, function () {
            $this->expectException(\LogicException::class);
            InventoryMovement::firstOrFail()->delete();
        });
    }
}
