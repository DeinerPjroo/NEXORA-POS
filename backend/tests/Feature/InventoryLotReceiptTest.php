<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryLotReceiptTest extends TestCase
{
    use RefreshDatabase;

    private $owner;

    private int $branch;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = app(RegisterCompany::class)->execute(['company_name' => 'Lotes', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'lots@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->branch = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->item = $this->postJson('/api/v1/inventory/items', [...$this->key(), 'name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/movements', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'expected_quantity' => '0', 'quantity' => '2', 'direction' => 'in', 'reason' => 'Existencia anterior sin lote'])->assertOk();
    }

    private function key(): array
    {
        return ['idempotency_key' => (string) Str::uuid()];
    }

    private function url(): string
    {
        return '/api/v1/inventory/items/'.$this->item.'/lot-receipts';
    }

    private function body(array $overrides = []): array
    {
        return [...$this->key(), 'branch_id' => $this->branch, 'revision' => 1, 'expected_quantity' => '2', 'quantity' => '1.25', 'lot_code' => 'LOTE-01', 'expires_on' => '2026-11-28', 'expected_timezone' => 'America/Bogota', 'confirmed_received' => true, 'reason' => 'Recepcion fisica comprobada', ...$overrides];
    }

    public function test_receipt_reuses_stock_replays_once_preserves_timezone_and_does_not_tag_legacy_stock(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-29 04:30:00', 'UTC'));
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertOk()->assertJsonPath('meta.total', 0);
        $body = $this->body();
        $receipt = $this->postJson($this->url(), $body)->assertOk()->assertJsonPath('data.quantity', '1.2500')->assertJsonPath('data.timezone', 'America/Bogota')->assertJsonPath('data.confirmed_received', true)->json('data.id');
        $this->postJson($this->url(), $body)->assertOk()->assertJsonPath('data.id', $receipt);
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.expiry_status', 'today');
        $this->owner->tenant()->update(['timezone' => 'UTC']);
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.expiry_status', 'today');
        $this->travel(1)->hours();
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.expiry_status', 'expired');
        $this->postJson($this->url(), $this->body(['expected_timezone' => 'UTC', 'revision' => 2, 'expected_quantity' => '3.25', 'expires_on' => null]))->assertOk();
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.expiry_status', 'unknown');
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.quantity', '4.5000');
        $this->assertDatabaseCount('inventory_lot_receipts', 2);
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_receipt_conflicts_and_failed_audit_roll_back_stock_and_metadata(): void
    {
        $this->postJson($this->url(), $this->body(['revision' => 0]))->assertConflict();
        $this->postJson($this->url(), $this->body(['expected_timezone' => 'UTC']))->assertConflict();
        $this->postJson($this->url(), $this->body(['confirmed_received' => false]))->assertUnprocessable();
        $this->postJson($this->url(), $this->body(['expires_on' => '2026-02-30']))->assertUnprocessable();
        $this->postJson($this->url(), $this->body(['inventory_movement_id' => 1]))->assertUnprocessable();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.lot.received') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->body();
        $this->postJson($this->url(), $body)->assertServerError();
        $this->assertDatabaseCount('inventory_lot_receipts', 0);
        $this->assertDatabaseCount('inventory_movements', 1);
        $fail = false;
        $this->postJson($this->url(), $body)->assertOk();
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.quantity', '3.2500')->assertJsonPath('data.revision', 2);
    }

    public function test_receipt_permissions_tenant_and_revoked_branch_apply_to_replay_and_read(): void
    {
        $body = $this->body();
        $this->postJson($this->url(), $body)->assertOk();
        $courier = app(TenantContext::class)->run($this->owner->tenant_id, fn () => User::factory()->create(['role_id' => Role::where('name', 'Repartidor')->firstOrFail()->id, 'all_branches' => true]));
        $this->actingAs($courier)->postJson($this->url(), $body)->assertForbidden();
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertForbidden();
        $foreign = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'lot-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($foreign)->postJson($this->url(), $body)->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->postJson($this->url(), $body)->assertNotFound();
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertNotFound();
        $this->assertDatabaseCount('inventory_lot_receipts',1);
    }
}
