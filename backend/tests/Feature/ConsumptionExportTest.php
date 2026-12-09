<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsumptionExportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    private int $item;

    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = $this->company('prep@example.test');
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        [$this->branch,$this->item] = app(TenantContext::class)->run($this->owner->tenant_id, fn () => [Branch::firstOrFail()->id, InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id]);
        $category = $this->postJson('/api/v1/categories', ['name' => 'Carta', 'color' => '#7258df', 'is_active' => true])->assertCreated()->json('id');
        $this->product = $this->postJson('/api/v1/products', ['name' => 'Pizza', 'sku' => 'PIZZA', 'sale_price' => '18000', 'currency' => 'COP', 'category_id' => $category, 'is_active' => true, 'is_available' => true])->assertCreated()->json('data.id');
        $station = $this->postJson('/api/v1/kitchen-stations', [...$this->key(), 'branch_id' => $this->branch, 'name' => 'Pizzas', 'color' => '#7258df', 'target_minutes' => 10, 'is_active' => true])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/kitchen-routes', [...$this->key(), 'branch_id' => $this->branch, 'product_id' => $this->product, 'product_revision' => 1, 'kitchen_station_id' => $station, 'is_active' => true])->assertOk();
        $this->postJson('/api/v1/recipe-costs/items/'.$this->item, [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'unit_cost' => '3000', 'currency' => 'COP', 'expected_timezone' => $this->owner->tenant()->firstOrFail()->timezone, 'effective_on' => '2000-01-01', 'source' => 'Compra documentada', 'reason' => 'Costo autorizado'])->assertCreated();
    }

    private function company(string $email): User
    {
        return app(RegisterCompany::class)->execute(['company_name' => 'Preparaciones', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => $email, 'password' => 'SeguraNexora123']);
    }

    private function key(): array
    {
        return ['idempotency_key' => (string) Str::uuid()];
    }

    private function recipe(string $quantity = '250', int $portions = 1): array
    {
        return $this->postJson('/api/v1/recipes', [...$this->key(), 'revision' => 0, 'kind' => 'product', 'product_id' => $this->product, 'product_revision' => 2, 'name' => 'Pizza base', 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => $portions, 'waste_percent' => '10', 'is_active' => true, 'reason' => 'Receta verificada', 'ingredients' => [['inventory_item_id' => $this->item, 'quantity' => $quantity, 'unit' => 'g']]])->assertCreated()->json('data');
    }

    private function stock(string $quantity = '2'): void
    {
        $this->postJson('/api/v1/inventory/items/'.$this->item.'/movements', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'expected_quantity' => '0', 'quantity' => $quantity, 'direction' => 'in', 'reason' => 'Recepcion fisica confirmada'])->assertOk();
    }

    private function enable(array $extra = [])
    {
        return $this->putJson('/api/v1/inventory-consumption/policy', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'is_enabled' => true, 'allow_unassigned' => true, 'reason' => 'Stock apto sin lote autorizado', ...$extra]);
    }

    private function work(int $quantity = 2, bool $delivery = false, bool $dispatch = true): array
    {
        $order = $this->postJson('/api/v1/orders', [...$this->key(), 'branch_id' => $this->branch, 'channel' => $delivery ? 'delivery' : 'takeaway', 'currency' => 'COP', ...($delivery ? ['delivery' => ['recipient_name' => 'Cliente', 'phone' => '3001234567', 'address' => 'Calle principal 123']] : []), 'items' => [['product_id' => $this->product, 'product_revision' => 2, 'quantity' => $quantity, 'expected_unit_price' => '18000']]])->assertCreated()->json('data');
        if (! $dispatch) {
            return [$order, null];
        }
        $ticket = $this->postJson('/api/v1/orders/'.$order['id'].'/kitchen-dispatch', [...$this->key(), 'order_revision' => $order['revision']])->assertCreated()->json('data.tickets.0');

        return [$order, $ticket];
    }

    private function start(array $ticket, ?array $body = null)
    {
        return $this->postJson('/api/v1/kitchen-tickets/'.$ticket['id'].'/status', $body ?? [...$this->key(), 'revision' => $ticket['revision'], 'status' => 'preparing']);
    }

    private function consumedEntry(bool $lot = false, ?string $expires = null): array
    {
        $this->recipe();
        if ($lot) {
            $this->assignedLot('RECUPERABLE', '2', $expires ?? '2099-01-01');
        } else {
            $this->stock();
        }
        $this->enable(['allow_fefo' => $lot, 'allow_unassigned' => ! $lot])->assertOk();
        [, $ticket] = $this->work();
        $this->start($ticket)->assertOk();

        return $this->getJson('/api/v1/inventory-consumption?branch_id='.$this->branch)->assertOk()->json('data.0.entries.0');
    }

    private function exportUrl(string $from, string $to): string
    {
        return '/api/v1/inventory-consumption/report/export?branch_id='.$this->branch.'&from='.$from.'&to='.$to.'&expected_timezone=America%2FBogota';
    }

    public function test_export_preserves_full_report_and_negative_net_without_writing_stock_or_money(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00', 'America/Bogota'));
        $entry = $this->consumedEntry();
        $path = '/api/v1/inventory-consumption/entries/'.$entry['id'].'/resolutions';
        $this->postJson($path, [...$this->key(), 'quantity' => '0.2', 'confirmed_quantity' => true, 'reason' => 'Merma identificada', 'revision' => 0, 'expected_remaining' => '0.5', 'kind' => 'waste'])->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'America/Bogota'));
        $this->postJson($path, [...$this->key(), 'quantity' => '0.1', 'confirmed_quantity' => true, 'reason' => 'Recuperacion fisica', 'revision' => 1, 'expected_remaining' => '0.3', 'kind' => 'recover'])->assertOk();
        $audit = DB::table('audit_logs')->count();
        $movements = DB::table('inventory_movements')->count();
        $this->getJson($this->exportUrl('2026-12-02', '2026-12-02'))->assertOk()->assertJsonPath('summary.0.unit', 'kg')->assertJsonPath('summary.0.net_outflow_quantity', '-0.1000');
        $r = $this->getJson($this->exportUrl('2026-12-01', '2026-12-02').'&page=2')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('consumption_rows.0.3', '0.5000')->assertJsonPath('consumption_rows.0.4', '0.2000')->assertJsonPath('consumption_rows.0.6', '0.4000')->json();
        $f = tempnam(sys_get_temp_dir(), 'consumos-');
        file_put_contents($f, base64_decode($r['spreadsheet_base64'], true));
        try {
            $z = new \ZipArchive;
            $this->assertTrue($z->open($f));
            $this->assertStringContainsString('name="Consumos"', $z->getFromName('xl/workbook.xml'));
            $this->assertStringNotContainsString('<f>', $z->getFromName('xl/worksheets/sheet1.xml'));
            $z->close();
        } finally {
            unlink($f);
        }
        $this->assertDatabaseCount('audit_logs', $audit);
        $this->assertDatabaseCount('inventory_movements', $movements);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseHas('inventory_balances', ['quantity' => '1.6000']);
        $this->travelBack();
    }

    public function test_export_requires_original_permissions_branch_and_fresh_timezone(): void
    {
        $date = now('America/Bogota')->toDateString();
        $url = $this->exportUrl($date, $date);
        $this->getJson(str_replace('America%2FBogota', 'UTC', $url))->assertConflict();
        $other = $this->company('other-export@example.test');
        $this->actingAs($other);
        $this->getJson($url)->assertNotFound();
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertNotFound();
        $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Solo inventario', 'is_owner' => false]));
        $role->permissions()->attach(Permission::where('key', 'inventory.view')->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertForbidden();
    }

    public function test_consumption_export_keeps_all_pages_and_separate_units(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00', 'America/Bogota'));
        $ingredients = [];
        for ($i = 0; $i < 21; $i++) {
            $unit = $i === 20 ? 'l' : 'kg';
            $id = $this->postJson('/api/v1/inventory/items', [...$this->key(), 'name' => 'Insumo '.$i, 'code' => 'I'.$i, 'unit' => $unit])->assertCreated()->json('data.id');
            $this->postJson('/api/v1/inventory/items/'.$id.'/movements', [...$this->key(), 'branch_id' => $this->branch, 'revision' => 0, 'expected_quantity' => '0', 'quantity' => '2', 'direction' => 'in', 'reason' => 'Recepcion fisica confirmada'])->assertOk();
            $ingredients[] = ['inventory_item_id' => $id, 'quantity' => '1', 'unit' => $unit];
        }
        $this->postJson('/api/v1/recipes', [...$this->key(), 'revision' => 0, 'kind' => 'product', 'product_id' => $this->product, 'product_revision' => 2, 'name' => 'Receta de reporte', 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => 1, 'waste_percent' => '0', 'is_active' => true, 'reason' => 'Receta verificada', 'ingredients' => $ingredients])->assertCreated();
        $this->enable()->assertOk();
        [, $ticket] = $this->work();
        $this->start($ticket)->assertOk();
        $url = $this->exportUrl('2026-12-01', '2026-12-01');
        $this->getJson($url.'&page=2')->assertOk()->assertJsonPath('count', 21)->assertJsonCount(21, 'consumption_rows')->assertJsonPath('summary.0.unit', 'kg')->assertJsonPath('summary.0.consumed_quantity', '40.0000')->assertJsonPath('summary.1.unit', 'l')->assertJsonPath('summary.1.consumed_quantity', '2.0000')->assertJsonPath('consumption_rows.20.1', 'l');
        $this->assertDatabaseCount('inventory_consumption_entries', 21);
        $this->travelBack();
    }
}
