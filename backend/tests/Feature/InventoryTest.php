<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\Permission;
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

    public function test_movement_report_preserves_snapshots_counts_pagination_units_and_full_export(): void
    {
        $this->postJson($this->url(), $this->move())->assertOk();
        $count = [...$this->key(), 'branch_id' => $this->branch, 'revision' => 1, 'expected_quantity' => '1.25', 'counted_quantity' => '1.25', 'confirmed_count' => true, 'reason' => 'Conteo fisico real'];
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/counts', $count)->assertOk();
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/counts', [...$count, ...$this->key(), 'revision' => 2, 'counted_quantity' => '1'])->assertOk();
        $quantity = '1.0000';
        for ($i = 0; $i < 21; $i++) {
            $this->postJson($this->url(), $this->move(['revision' => $i + 3, 'expected_quantity' => $quantity, 'quantity' => '0.1']))->assertOk();
            $quantity = bcadd($quantity, '0.1', 4);
        }
        $zone = $this->owner->tenant->timezone;
        $day = now($zone)->format('Y-m-d');
        $url = '/api/v1/inventory/movements/report?branch_id='.$this->branch.'&from='.$day.'&to='.$day.'&expected_timezone='.urlencode($zone);
        $this->getJson($url)->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 24)->assertJsonPath('summary_rows.0.2', '3.3500')->assertJsonPath('summary_rows.0.3', '0.2500')->assertJsonPath('summary_rows.0.4', '3.1000');
        $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson($url.'&kind=count')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('summary_rows.0.3', '0.2500');
        $this->getJson($url.'&kind=out')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.7', '1.2500')->assertJsonPath('data.0.8', '1.0000');
        $this->getJson($url.'&actor_id=999999')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'&search=NoExiste')->assertOk()->assertJsonCount(0, 'data');
        $export = $this->getJson($url.'&export=1&page=99')->assertOk()->assertJsonPath('count', 24)->assertJsonCount(24, 'activity_rows')->json();
        $this->assertStringStartsWith('PK', base64_decode($export['spreadsheet_base64']));
        $this->getJson(str_replace(urlencode($zone), 'Asia%2FTokyo', $url))->assertConflict();
        $this->getJson(str_replace('from='.$day, 'from=2020-01-01', $url))->assertUnprocessable();
        $this->assertDatabaseCount('inventory_movements', 23);
        $this->assertDatabaseCount('inventory_counts', 2);
        $this->getJson('/api/v1/inventory?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.quantity', '3.1000')->assertJsonPath('data.0.revision', 24);
    }

    public function test_movement_report_requires_permission_and_authorized_tenant_and_branch(): void
    {
        $zone = $this->owner->tenant->timezone;
        $day = now($zone)->format('Y-m-d');
        $url = '/api/v1/inventory/movements/report?branch_id='.$this->branch.'&from='.$day.'&to='.$day.'&expected_timezone='.urlencode($zone);
        $foreign = app(RegisterCompany::class)->execute(['company_name' => 'Otra reporte', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'movement-foreign@example.test', 'password' => 'SeguraNexora123']);
        $lotUrl = '/api/v1/inventory/lots/report?branch_id='.$this->branch.'&expected_timezone='.urlencode($zone);
        $this->actingAs($foreign)->getJson($lotUrl)->assertNotFound();
        $this->getJson($url)->assertNotFound();
        $this->getJson($url.'&export=1')->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->getJson($lotUrl)->assertNotFound();
        $this->getJson($url)->assertNotFound();
        $this->owner->all_branches = true;
        $this->owner->save();
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Solo reporte', 'is_owner' => false]));
        $role->permissions()->attach(Permission::where('key', 'inventory.view')->first()->id, ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->getJson($lotUrl)->assertOk();
        $this->getJson($url)->assertOk();
        $role->permissions()->detach();
        $this->actingAs($this->owner->fresh())->getJson($lotUrl)->assertForbidden();
        $this->getJson($lotUrl.'&export=1')->assertForbidden();
        $this->getJson($url)->assertForbidden();
        $this->getJson($url.'&export=1')->assertForbidden();
    }

    public function test_stock_report_separates_units_reference_and_exports_all_pages_without_mutations(): void
    {
        $this->postJson($this->url(), $this->move())->assertOk();
        $oil = $this->postJson('/api/v1/inventory/items', [...$this->key(), 'name' => 'Aceite', 'code' => 'OIL-REPORT', 'unit' => 'l'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/inventory/items/'.$oil.'/movements', $this->move(['quantity' => '4']))->assertOk();
        app(TenantContext::class)->run($this->owner->tenant_id, function () {
            for ($index = 0; $index < 21; $index++) {
                InventoryItem::create(['name' => 'Sin entrada '.$index, 'code' => 'ZERO-REPORT-'.$index, 'unit' => 'unit']);
            }
        });
        $url = '/api/v1/inventory/report?branch_id='.$this->branch;
        $result = $this->getJson($url)->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 23)->json();
        $summary = collect($result['summary'])->keyBy('unit');
        $this->assertSame('1.2500', $summary['kg']['quantity']);
        $this->assertSame('4.0000', $summary['l']['quantity']);
        $this->assertSame(21, $summary['unit']['zero']);
        $this->assertNull($summary['kg']['low']);
        $this->getJson($url.'&unit=kg&threshold=2&state=low')->assertOk()->assertJsonPath('data.0.state', 'low')->assertJsonPath('summary.0.low', 1)->assertJsonPath('data.0.unassigned_quantity', '1.2500');
        $this->getJson($url.'&unit=kg&threshold=2&state=positive')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($url.'&state=low')->assertUnprocessable();
        $this->getJson($url.'&threshold=2')->assertUnprocessable();
        $this->getJson($url.'&unit=unit&threshold=1.1')->assertUnprocessable();
        $export = $this->getJson($url.'&page=99&export=1')->assertOk()->assertJsonCount(23, 'activity_rows')->assertJsonPath('summary', [])->assertJsonCount(3, 'sections.0.rows')->json();
        $this->assertStringContainsString('sin periodo historico', $export['period_label']);
        $this->assertNotEmpty(base64_decode($export['spreadsheet_base64'], true));
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_stock_report_requires_scope_and_inventory_view_without_manage(): void
    {
        $url = '/api/v1/inventory/report?branch_id='.$this->branch;
        $foreign = app(RegisterCompany::class)->execute(['company_name' => 'Ajena reporte', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'inventory-report-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($foreign)->getJson($url)->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->getJson($url.'&export=1')->assertNotFound();
        $this->owner->all_branches = true;
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Lectura inventario']));
        $role->permissions()->attach(Permission::where('key', 'inventory.view')->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->getJson($url)->assertOk();
        $this->getJson($url.'&export=1')->assertOk();
        $role->permissions()->detach();
        $this->actingAs($this->owner->fresh())->getJson($url)->assertForbidden();
        $this->getJson($url.'&export=1')->assertForbidden();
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

    private function destination(): int
    {
        return app(TenantContext::class)->run($this->owner->tenant_id, fn () => Branch::create(['name' => 'Destino', 'code' => 'DEST', 'is_active' => true])->id);
    }

    private function transferBody(int $destination): array
    {
        return [...$this->key(), 'from_branch_id' => $this->branch, 'to_branch_id' => $destination, 'from_revision' => 1, 'to_revision' => 0, 'from_quantity' => '5', 'to_quantity' => '0', 'quantity' => '2.125', 'reason' => 'Traslado fisico completado', 'confirmed_handover' => true];
    }

    public function test_transfer_conserves_stock_links_legs_and_replays_once(): void
    {
        $this->postJson($this->url(), $this->move(['quantity' => '5']))->assertOk();
        $destination = $this->destination();
        $body = $this->transferBody($destination);
        $url = '/api/v1/inventory/items/'.$this->item.'/transfers';
        $transfer = $this->postJson($url, $body)->assertOk()->json('data.id');
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.id', $transfer);
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.quantity', '2.8750')->assertJsonPath('data.revision', 2);
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$destination)->assertOk()->assertJsonPath('data.quantity', '2.1250')->assertJsonPath('data.revision', 1);
        $this->getJson($this->url().'?branch_id='.$destination)->assertOk()->assertJsonPath('data.0.inventory_transfer_id', $transfer)->assertJsonPath('data.0.direction', 'in');
        $zone = $this->owner->tenant()->firstOrFail()->timezone;
        $day = now($zone)->format('Y-m-d');
        $this->getJson('/api/v1/inventory/movements/report?branch_id='.$this->branch.'&from='.$day.'&to='.$day.'&kind=transfer&expected_timezone='.urlencode($zone))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.5', 'Salida')->assertJsonPath('data.0.6', '2.1250');
        $this->assertDatabaseCount('inventory_transfers', 1);
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_transfer_conflicts_and_audit_failure_roll_back_both_branches(): void
    {
        $this->postJson($this->url(), $this->move(['quantity' => '5']))->assertOk();
        $destination = $this->destination();
        $body = $this->transferBody($destination);
        $url = '/api/v1/inventory/items/'.$this->item.'/transfers';
        $this->postJson($url, [...$body, 'to_revision' => 1])->assertConflict();
        $this->postJson($url, [...$body, 'quantity' => '6'])->assertUnprocessable();
        $this->postJson($url, [...$body, 'confirmed_handover' => false])->assertUnprocessable();
        $this->postJson($url, [...$body, 'to_branch_id' => $this->branch])->assertUnprocessable();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.transfer.recorded') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('inventory_transfers', 0);
        $this->assertDatabaseCount('inventory_balances', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
        $fail = false;
        $this->postJson($url, $body)->assertOk();
    }

    public function test_transfer_replay_requires_both_branches_and_rejects_foreign_destination(): void
    {
        $this->postJson($this->url(), $this->move(['quantity' => '5']))->assertOk();
        $destination = $this->destination();
        $body = $this->transferBody($destination);
        $url = '/api/v1/inventory/items/'.$this->item.'/transfers';
        $foreign = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'transfer-other@example.test', 'password' => 'SeguraNexora123']);
        $foreignBranch = app(TenantContext::class)->run($foreign->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->postJson($url, [...$body, 'to_branch_id' => $foreignBranch])->assertNotFound();
        $this->postJson($url, $body)->assertOk();
        $this->owner->branches()->attach($this->branch, ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->postJson($url, $body)->assertNotFound();
        $this->assertDatabaseCount('inventory_transfers', 1);
    }

    private function countBody(array $overrides = []): array
    {
        return [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'expected_quantity' => '0', 'counted_quantity' => '5.5', 'confirmed_count' => true, 'reason' => 'Conteo fisico confirmado', ...$overrides];
    }

    public function test_counts_compute_differences_replay_and_keep_zero_difference_history(): void
    {
        $url = '/api/v1/inventory/items/'.$this->item.'/counts';
        $body = $this->countBody();
        $first = $this->postJson($url, $body)->assertOk()->assertJsonPath('data.difference', '5.5000')->json('data.id');
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.id', $first);
        $this->postJson($url, $this->countBody(['revision' => 1, 'expected_quantity' => '5.5']))->assertOk()->assertJsonPath('data.difference', '0.0000');
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->postJson($url, $this->countBody(['revision' => 2, 'expected_quantity' => '5.5', 'counted_quantity' => '0']))->assertOk()->assertJsonPath('data.difference', '-5.5000');
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.quantity', '0.0000')->assertJsonPath('data.revision', 3);
        $this->getJson($url.'?branch_id='.$this->branch)->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('data.1.difference', '0.0000');
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.1.inventory_count_id', $first);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_count_conflicts_validation_and_audit_failure_preserve_stock(): void
    {
        $url = '/api/v1/inventory/items/'.$this->item.'/counts';
        $this->postJson($url, $this->countBody(['difference' => '10']))->assertUnprocessable();
        $this->postJson($url, $this->countBody(['confirmed_count' => false]))->assertUnprocessable();
        $this->postJson($url, $this->countBody(['revision' => 1]))->assertConflict();
        $this->postJson($url, $this->countBody(['counted_quantity' => '-1']))->assertUnprocessable();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.count.recorded') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = $this->countBody();
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('inventory_balances', 0);
        $this->assertDatabaseCount('inventory_counts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $fail = false;
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, $this->countBody())->assertConflict();
        $unit = $this->postJson('/api/v1/inventory/items', [...$this->key(), 'name' => 'Vasos', 'code' => 'VASOS', 'unit' => 'unit'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/inventory/items/'.$unit.'/counts', $this->countBody(['counted_quantity' => '1.5']))->assertUnprocessable();
    }

    public function test_count_isolation_permissions_and_revoked_branch_replay(): void
    {
        $url = '/api/v1/inventory/items/'.$this->item.'/counts';
        $body = $this->countBody();
        $this->postJson($url, $body)->assertOk();
        $foreign = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'count-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($foreign)->postJson($url, $body)->assertNotFound();
        $this->getJson($url.'?branch_id='.$this->branch)->assertNotFound();
        $user = app(TenantContext::class)->run($this->owner->tenant_id, fn () => User::factory()->create(['role_id' => Role::where('name', 'Repartidor')->firstOrFail()->id, 'all_branches' => true]));
        $this->actingAs($user)->postJson($url, $body)->assertForbidden();
        $this->getJson($url.'?branch_id='.$this->branch)->assertForbidden();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->postJson($url, $body)->assertNotFound();
        $this->assertDatabaseCount('inventory_counts', 1);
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
