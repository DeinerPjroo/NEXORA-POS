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
use Illuminate\Support\Facades\DB;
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

    public function test_lot_report_keeps_unverified_distinct_and_exports_current_balances_without_mutation(): void
    {
        $receipt = $this->postJson($this->url(), $this->body(['expires_on' => null]))->assertOk()->json('data.id');
        $url = '/api/v1/inventory/lots/report?branch_id='.$this->branch.'&expected_timezone=America%2FBogota';
        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.assigned_quantity', null)->assertJsonPath('data.0.expiry_status', 'unknown')->assertJsonPath('summary.0.unverified', 1);
        $this->postJson('/api/v1/inventory/lot-receipts/'.$receipt.'/allocations', $this->actionBody())->assertOk();
        $today = now('America/Bogota')->format('Y-m-d');
        $this->postJson($this->url(), $this->body(['revision' => 3, 'expected_quantity' => '3.25', 'expires_on' => $today, 'lot_code' => 'HOY']))->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('summary.0.assigned', '1.0000')->assertJsonPath('summary.0.unverified', 1)->assertJsonPath('summary.0.unknown', '1.0000');
        $this->getJson($url.'&stock=positive')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $receipt);
        $this->getJson($url.'&expiry=today')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.lot_code', 'HOY');
        $this->getJson($url.'&stock=zero')->assertOk()->assertJsonCount(0, 'data');
        $export = $this->getJson($url.'&export=1&page=99')->assertOk()->assertJsonPath('count', 2)->assertJsonCount(2, 'activity_rows')->json();
        $this->assertStringStartsWith('PK', base64_decode($export['spreadsheet_base64']));
        $this->assertStringContainsString('actuales', $export['period_label']);
        $this->getJson(str_replace('America%2FBogota', 'Asia%2FTokyo', $url))->assertConflict();
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertDatabaseCount('inventory_lot_balances', 1);
    }

    public function test_lot_report_separates_expired_and_upcoming_dates_without_assuming_stock(): void
    {
        $today = CarbonImmutable::today('America/Bogota');
        $this->postJson($this->url(), $this->body(['expires_on' => $today->subDay()->format('Y-m-d')]))->assertOk();
        $this->postJson($this->url(), $this->body(['revision' => 2, 'expected_quantity' => '3.25', 'expires_on' => $today->addDays(7)->format('Y-m-d'), 'lot_code' => 'PROXIMO']))->assertOk();
        $url = '/api/v1/inventory/lots/report?branch_id='.$this->branch.'&expected_timezone=America%2FBogota';
        $this->getJson($url.'&expiry=expired')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.lot_code', 'LOTE-01')->assertJsonPath('summary.0.expired', '0.0000')->assertJsonPath('summary.0.unverified', 1);
        $this->getJson($url.'&expiry=soon')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.lot_code', 'PROXIMO');
    }

    public function test_lot_report_expiry_uses_original_receipt_timezone_not_current_company_zone(): void
    {
        CarbonImmutable::setTestNow('2026-12-10 01:00:00 UTC');
        try {
            $this->postJson($this->url(), $this->body(['expires_on' => '2026-12-09']))->assertOk();
            DB::table('tenants')->where('id', $this->owner->tenant_id)->update(['timezone' => 'Asia/Tokyo']);
            $this->getJson('/api/v1/inventory/lots/report?branch_id='.$this->branch.'&expected_timezone=Asia%2FTokyo&expiry=today')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.timezone', 'America/Bogota')->assertJsonPath('data.0.expiry_status', 'today');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_stock_report_uses_verified_lot_balances_without_inventing_assignments(): void
    {
        $receipt = $this->postJson($this->url(), $this->body(['expires_on' => null]))->assertOk()->json('data.id');
        $url = '/api/v1/inventory/report?branch_id='.$this->branch;
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.quantity', '3.2500')->assertJsonPath('data.0.assigned_quantity', '0.0000')->assertJsonPath('data.0.unassigned_quantity', '3.2500');
        $this->postJson('/api/v1/inventory/lot-receipts/'.$receipt.'/allocations', $this->actionBody())->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.quantity', '3.2500')->assertJsonPath('data.0.assigned_quantity', '1.0000')->assertJsonPath('data.0.unassigned_quantity', '2.2500');
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('inventory_lot_balances', 1);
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

    private function actionBody(array $overrides = []): array
    {
        return [...$this->key(), 'revision' => 2, 'expected_quantity' => '3.25', 'lot_revision' => 0, 'expected_lot_quantity' => '0', 'quantity' => '1', 'confirmed_quantity' => true, 'reason' => 'Existencia fisica verificada', ...$overrides];
    }

    public function test_assignment_preserves_global_stock_and_withdrawal_debits_exact_lot(): void
    {
        $receipt = $this->postJson($this->url(), $this->body(['expires_on' => '2099-01-01']))->assertOk()->json('data.id');
        $base = '/api/v1/inventory/lot-receipts/'.$receipt;
        $body = $this->actionBody();
        $event = $this->postJson($base.'/allocations', $body)->assertOk()->assertJsonPath('data.inventory_movement_id', null)->json('data.id');
        $this->postJson($base.'/allocations', $body)->assertOk()->assertJsonPath('data.id', $event);
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.quantity', '3.2500')->assertJsonPath('data.assigned_quantity', '1.0000')->assertJsonPath('data.unassigned_quantity', '2.2500')->assertJsonPath('data.revision', 3);
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/movements', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 3, 'expected_quantity' => '3.25', 'quantity' => '3', 'direction' => 'out', 'reason' => 'No consumir lote asignado'])->assertUnprocessable();
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/counts', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 3, 'expected_quantity' => '3.25', 'counted_quantity' => '0.5', 'confirmed_count' => true, 'reason' => 'No sobrescribir lotes'])->assertUnprocessable();
        $destination = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Branch::create(['name' => 'Destino', 'code' => 'DEST', 'is_active' => true])->id);
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/transfers', [...$this->key(), 'from_branch_id' => $this->branch, 'to_branch_id' => $destination, 'from_revision' => 3, 'to_revision' => 0, 'from_quantity' => '3.25', 'to_quantity' => '0', 'quantity' => '3', 'reason' => 'No trasladar lotes como anonimos', 'confirmed_handover' => true])->assertUnprocessable();
        $this->assertDatabaseCount('inventory_transfers', 0);
        $withdraw = $this->actionBody(['revision' => 3, 'lot_revision' => 1, 'expected_lot_quantity' => '1', 'quantity' => '0.25', 'purpose' => 'usage']);
        $this->postJson($base.'/withdrawals', $withdraw)->assertOk()->assertJsonPath('data.after_quantity', '0.7500');
        $this->postJson($base.'/withdrawals', $withdraw)->assertOk();
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.quantity', '3.0000')->assertJsonPath('data.assigned_quantity', '0.7500')->assertJsonPath('data.revision', 4);
        $this->postJson($base.'/allocations', $this->actionBody(['revision' => 4, 'expected_quantity' => '3', 'lot_revision' => 2, 'expected_lot_quantity' => '0.75', 'quantity' => '0']))->assertOk();
        $this->getJson($base.'/events')->assertOk()->assertJsonPath('meta.total', 3);
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_expiry_and_audit_failure_do_not_silently_change_lot_or_global_stock(): void
    {
        $receipt = $this->postJson($this->url(), $this->body(['expires_on' => '2000-01-01']))->assertOk()->json('data.id');
        $base = '/api/v1/inventory/lot-receipts/'.$receipt;
        $this->postJson($base.'/allocations', $this->actionBody(['quantity' => '1.3']))->assertUnprocessable();
        $this->postJson($base.'/allocations', $this->actionBody(['confirmed_quantity' => false]))->assertUnprocessable();
        $this->postJson($base.'/allocations', $this->actionBody())->assertOk();
        $body = $this->actionBody(['revision' => 3, 'expected_lot_quantity' => '1', 'lot_revision' => 1, 'quantity' => '0.5', 'purpose' => 'usage']);
        $this->postJson($base.'/withdrawals', $body)->assertUnprocessable();
        $body['purpose'] = 'discard';
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.lot.stock_recorded') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($base.'/withdrawals', $body)->assertServerError();
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.quantity', '3.2500')->assertJsonPath('data.assigned_quantity', '1.0000')->assertJsonPath('data.revision', 3);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('inventory_lot_events', 1);
        $fail = false;
        $this->postJson($base.'/withdrawals', $body)->assertOk()->assertJsonPath('data.purpose', 'discard');
        $this->postJson($base.'/allocations', $this->actionBody())->assertConflict();
    }

    public function test_assignments_cannot_exceed_the_unassigned_global_pool(): void
    {
        $one = $this->postJson($this->url(), $this->body(['expires_on' => null]))->assertOk()->json('data.id');
        $two = $this->postJson($this->url(), $this->body(['revision' => 2, 'expected_quantity' => '3.25', 'expires_on' => null]))->assertOk()->json('data.id');
        $this->postJson('/api/v1/inventory/lot-receipts/'.$one.'/allocations', $this->actionBody(['revision' => 3, 'expected_quantity' => '4.5', 'quantity' => '1.25']))->assertOk();
        $this->postJson('/api/v1/inventory/lot-receipts/'.$two.'/allocations', $this->actionBody(['revision' => 4, 'expected_quantity' => '4.5', 'quantity' => '1.25']))->assertOk();
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/movements', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 5, 'expected_quantity' => '4.5', 'quantity' => '2', 'direction' => 'out', 'reason' => 'Salida de stock sin asignar'])->assertOk();
        $this->postJson('/api/v1/inventory/lot-receipts/'.$one.'/allocations', $this->actionBody(['revision' => 6, 'expected_quantity' => '2.5', 'lot_revision' => 1, 'expected_lot_quantity' => '1.25', 'quantity' => '0.5']))->assertOk();
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/movements', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 7, 'expected_quantity' => '2.5', 'quantity' => '0.75', 'direction' => 'out', 'reason' => 'Salida de stock liberado'])->assertOk();
        $this->postJson('/api/v1/inventory/lot-receipts/'.$one.'/allocations', $this->actionBody(['revision' => 8, 'expected_quantity' => '1.75', 'lot_revision' => 2, 'expected_lot_quantity' => '0.5', 'quantity' => '0.75']))->assertUnprocessable();
    }

    public function test_lot_actions_reject_foreign_actors_and_revoked_branch_replay(): void
    {
        $receipt = $this->postJson($this->url(), $this->body())->assertOk()->json('data.id');
        $url = '/api/v1/inventory/lot-receipts/'.$receipt.'/allocations';
        $body = $this->actionBody();
        $this->postJson($url, $body)->assertOk();
        $courier = app(TenantContext::class)->run($this->owner->tenant_id, fn () => User::factory()->create(['role_id' => Role::where('name', 'Repartidor')->firstOrFail()->id, 'all_branches' => true]));
        $this->actingAs($courier)->postJson($url, $body)->assertForbidden();
        $foreign = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'lot-action-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($foreign)->postJson($url, $body)->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->postJson($url, $body)->assertNotFound();
        $this->getJson('/api/v1/inventory/lot-receipts/'.$receipt.'/events')->assertNotFound();
        $this->assertDatabaseCount('inventory_lot_events', 1);
    }

    private function lotTransferSetup(): array
    {
        $receipt = $this->postJson($this->url(), $this->body(['expires_on' => '2000-01-01']))->assertOk()->json('data.id');
        $this->postJson('/api/v1/inventory/lot-receipts/'.$receipt.'/allocations', $this->actionBody())->assertOk();
        $destination = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Branch::create(['name' => 'Lote destino', 'code' => 'LOT-DST', 'is_active' => true])->id);

        return [$receipt, $destination, [...$this->key(), 'revision' => 3, 'expected_quantity' => '3.25', 'lot_revision' => 1, 'expected_lot_quantity' => '1', 'to_branch_id' => $destination, 'to_revision' => 0, 'to_quantity' => '0', 'quantity' => '0.4', 'reason' => 'Traslado fisico de lote completado', 'confirmed_handover' => true]];
    }

    public function test_lot_transfer_conserves_metadata_balances_lineage_and_expiry_guards(): void
    {
        [$receipt,$destination,$body] = $this->lotTransferSetup();
        $url = '/api/v1/inventory/lot-receipts/'.$receipt.'/transfers';
        $this->owner->tenant()->update(['timezone' => 'UTC']);
        $transfer = $this->postJson($url, $body)->assertOk()->assertJsonPath('data.source_lot_receipt_id', $receipt)->json('data.id');
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.id', $transfer);
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.quantity', '2.8500')->assertJsonPath('data.assigned_quantity', '0.6000');
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$destination)->assertOk()->assertJsonPath('data.quantity', '0.4000')->assertJsonPath('data.assigned_quantity', '0.4000')->assertJsonPath('data.unassigned_quantity', '0.0000');
        $copy = $this->getJson($this->url().'?branch_id='.$destination)->assertOk()->assertJsonPath('data.0.lot_code', 'LOTE-01')->assertJsonPath('data.0.expires_on', '2000-01-01')->assertJsonPath('data.0.timezone', 'America/Bogota')->assertJsonPath('data.0.expiry_status', 'expired')->assertJsonPath('data.0.source_lot_receipt_id', $receipt)->assertJsonPath('data.0.inventory_transfer_id', $transfer)->json('data.0.id');
        $this->getJson('/api/v1/inventory/lot-receipts/'.$copy.'/events')->assertOk()->assertJsonPath('data.0.kind', 'transfer_in');
        $this->postJson('/api/v1/inventory/lot-receipts/'.$copy.'/withdrawals', $this->actionBody(['revision' => 1, 'expected_quantity' => '0.4', 'lot_revision' => 1, 'expected_lot_quantity' => '0.4', 'quantity' => '0.1', 'purpose' => 'usage']))->assertUnprocessable();
        $this->assertDatabaseCount('inventory_transfers', 1);
        $this->assertDatabaseCount('inventory_lot_receipts', 2);
        $this->assertDatabaseCount('inventory_movements', 4);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_lot_transfer_conflicts_and_failed_audit_roll_back_every_leg(): void
    {
        [$receipt,$destination,$body] = $this->lotTransferSetup();
        $url = '/api/v1/inventory/lot-receipts/'.$receipt.'/transfers';
        $this->postJson($url, [...$body, 'to_revision' => 1])->assertConflict();
        $this->postJson($url, [...$body, 'lot_revision' => 2])->assertConflict();
        $this->postJson($url, [...$body, 'quantity' => '1.1'])->assertUnprocessable();
        $this->postJson($url, [...$body, 'confirmed_handover' => false])->assertUnprocessable();
        $this->postJson($url, [...$body, 'expires_on' => '2099-01-01'])->assertUnprocessable();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.lot.transferred') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('inventory_transfers', 0);
        $this->assertDatabaseCount('inventory_lot_receipts', 1);
        $this->assertDatabaseCount('inventory_lot_events', 1);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.quantity', '3.2500')->assertJsonPath('data.assigned_quantity', '1.0000')->assertJsonPath('data.revision', 3);
        $fail = false;
        $this->postJson($url, $body)->assertOk();
    }

    public function test_lot_transfer_replay_requires_destination_access_and_rejects_foreign_branch(): void
    {
        [$receipt,$destination,$body] = $this->lotTransferSetup();
        $url = '/api/v1/inventory/lot-receipts/'.$receipt.'/transfers';
        $foreign = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'lot-transfer-other@example.test', 'password' => 'SeguraNexora123']);
        $foreignBranch = app(TenantContext::class)->run($foreign->tenant_id, fn () => Branch::firstOrFail()->id);
        $this->postJson($url, [...$body, 'to_branch_id' => $foreignBranch])->assertNotFound();
        $courier = app(TenantContext::class)->run($this->owner->tenant_id, fn () => User::factory()->create(['role_id' => Role::where('name', 'Repartidor')->firstOrFail()->id, 'all_branches' => true]));
        $this->actingAs($courier)->postJson($url, $body)->assertForbidden();
        $this->actingAs($this->owner)->postJson($url, $body)->assertOk();
        $this->owner->branches()->attach($this->branch, ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->postJson($url, $body)->assertNotFound();
        $this->assertDatabaseCount('inventory_transfers', 1);
    }

    private function countedLotSetup(): int
    {
        $receipt = $this->postJson($this->url(), $this->body())->assertOk()->json('data.id');
        $this->postJson('/api/v1/inventory/lot-receipts/'.$receipt.'/allocations', $this->actionBody())->assertOk();

        return $receipt;
    }

    public function test_lot_counts_adjust_only_the_delta_keep_zero_history_and_replay_once(): void
    {
        $receipt = $this->countedLotSetup();
        $url = '/api/v1/inventory/lot-receipts/'.$receipt.'/counts';
        $body = $this->actionBody(['revision' => 3, 'lot_revision' => 1, 'expected_lot_quantity' => '1', 'quantity' => '0.75']);
        $count = $this->postJson($url, $body)->assertOk()->assertJsonPath('data.difference', '-0.2500')->assertJsonPath('data.lot_before_quantity', '1.0000')->assertJsonPath('data.lot_counted_quantity', '0.7500')->assertJsonPath('data.counted_quantity', '3.0000')->json('data.id');
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.id', $count);
        $this->postJson($url, $this->actionBody(['revision' => 4, 'expected_quantity' => '3', 'lot_revision' => 2, 'expected_lot_quantity' => '0.75', 'quantity' => '0.75']))->assertOk()->assertJsonPath('data.difference', '0.0000');
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->postJson($url, $this->actionBody(['revision' => 5, 'expected_quantity' => '3', 'lot_revision' => 3, 'expected_lot_quantity' => '0.75', 'quantity' => '1']))->assertOk()->assertJsonPath('data.difference', '0.2500');
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.quantity', '3.2500')->assertJsonPath('data.assigned_quantity', '1.0000')->assertJsonPath('data.unassigned_quantity', '2.2500')->assertJsonPath('data.revision', 6);
        $this->getJson('/api/v1/inventory/lot-receipts/'.$receipt.'/events')->assertOk()->assertJsonPath('data.0.kind', 'count')->assertJsonPath('data.1.inventory_movement_id', null);
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.expires_on', '2026-11-28')->assertJsonPath('data.0.quantity', '1.2500');
        $this->postJson($url, $this->actionBody(['revision' => 6, 'expected_quantity' => '3.25', 'lot_revision' => 4, 'expected_lot_quantity' => '1', 'quantity' => '0']))->assertOk()->assertJsonPath('data.lot_counted_quantity', '0.0000')->assertJsonPath('data.counted_quantity', '2.2500');
        $this->assertDatabaseCount('inventory_counts', 4);
        $this->assertDatabaseCount('inventory_movements', 5);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_lot_count_rejects_unknown_and_stale_lots_and_rolls_back_audit_failure(): void
    {
        $receipt = $this->postJson($this->url(), $this->body())->assertOk()->json('data.id');
        $url = '/api/v1/inventory/lot-receipts/'.$receipt.'/counts';
        $this->postJson($url, $this->actionBody())->assertConflict();
        $this->postJson('/api/v1/inventory/lot-receipts/'.$receipt.'/allocations', $this->actionBody())->assertOk();
        $body = $this->actionBody(['revision' => 3, 'lot_revision' => 1, 'expected_lot_quantity' => '1', 'quantity' => '0.75']);
        $this->postJson($url, [...$body, 'quantity' => '1.3'])->assertUnprocessable();
        $this->postJson($url, [...$body, 'confirmed_quantity' => false])->assertUnprocessable();
        $this->postJson($url, [...$body, 'lot_revision' => 2])->assertConflict();
        $this->postJson($url, [...$body, 'purpose' => 'usage'])->assertUnprocessable();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'inventory.count.recorded') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->postJson($url, $body)->assertServerError();
        $this->assertDatabaseCount('inventory_counts', 0);
        $this->assertDatabaseCount('inventory_lot_events', 1);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.quantity', '3.2500')->assertJsonPath('data.assigned_quantity', '1.0000')->assertJsonPath('data.revision', 3);
        $fail = false;
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, [...$body, ...$this->key()])->assertConflict();
    }

    public function test_lot_count_preserves_other_lots_and_unassigned_stock(): void
    {
        $receipt = $this->countedLotSetup();
        $other = $this->postJson($this->url(), $this->body(['revision' => 3, 'expected_quantity' => '3.25', 'quantity' => '0.5', 'lot_code' => 'OTHER']))->assertOk()->json('data.id');
        $this->postJson('/api/v1/inventory/lot-receipts/'.$other.'/allocations', $this->actionBody(['revision' => 4, 'expected_quantity' => '3.75', 'quantity' => '0.5']))->assertOk();
        $this->postJson('/api/v1/inventory/lot-receipts/'.$receipt.'/counts', $this->actionBody(['revision' => 5, 'expected_quantity' => '3.75', 'lot_revision' => 1, 'expected_lot_quantity' => '1', 'quantity' => '0.25']))->assertOk()->assertJsonPath('data.counted_quantity', '3.0000');
        $this->getJson($this->url().'?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.0.assigned_quantity', '0.5000')->assertJsonPath('data.0.lot_revision', 1)->assertJsonPath('data.1.assigned_quantity', '0.2500');
        $this->getJson('/api/v1/inventory/items/'.$this->item.'/balance?branch_id='.$this->branch)->assertOk()->assertJsonPath('data.unassigned_quantity', '2.2500');
    }

    public function test_lot_count_permissions_tenant_and_revoked_branch_apply_to_replay(): void
    {
        $receipt = $this->countedLotSetup();
        $url = '/api/v1/inventory/lot-receipts/'.$receipt.'/counts';
        $body = $this->actionBody(['revision' => 3, 'lot_revision' => 1, 'expected_lot_quantity' => '1', 'quantity' => '0.75']);
        $this->postJson($url, $body)->assertOk();
        $courier = app(TenantContext::class)->run($this->owner->tenant_id, fn () => User::factory()->create(['role_id' => Role::where('name', 'Repartidor')->firstOrFail()->id, 'all_branches' => true]));
        $this->actingAs($courier)->postJson($url, $body)->assertForbidden();
        $foreign = app(RegisterCompany::class)->execute(['company_name' => 'Otra', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otro', 'email' => 'lot-count-other@example.test', 'password' => 'SeguraNexora123']);
        $this->actingAs($foreign)->postJson($url, $body)->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh())->postJson($url, $body)->assertNotFound();
        $this->assertDatabaseCount('inventory_counts', 1);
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
        $this->assertDatabaseCount('inventory_lot_receipts', 1);
    }
}
