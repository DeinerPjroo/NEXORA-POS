<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\InventoryItem;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class InventoryCostConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_competing_cost_revisions_and_exact_uuid_retry_preserve_history(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Costos SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'cost-sql@example.test', 'password' => 'SeguraNexora123']);
        [$item,$branch] = app(TenantContext::class)->run($actor->tenant_id, fn () => [InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id, Branch::firstOrFail()->id]);
        $job = ['operation' => 'inventory.cost', 'actor_id' => $actor->id, 'resource_id' => $item, 'data' => ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'revision' => 0, 'unit_cost' => '10000', 'currency' => 'COP', 'expected_timezone' => $actor->tenant()->firstOrFail()->timezone, 'effective_on' => '2000-01-01', 'source' => 'Compra validada', 'reason' => 'Costo concurrente autorizado']];
        $other = $job;
        $other['data']['idempotency_key'] = (string) Str::uuid();
        $other['data']['unit_cost'] = '20000';
        $accepted = array_column($this->race([$job, $other]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('inventory_item_costs', 1);
        $job['data']['revision'] = 1;
        $job['data']['idempotency_key'] = (string) Str::uuid();
        $job['data']['unit_cost'] = '30000';
        $this->assertSame([true, true], array_column($this->race([$job, $job]), 'accepted'));
        $this->assertDatabaseCount('inventory_item_costs', 2);
        $this->assertDatabaseHas('inventory_item_costs', ['revision' => 2, 'unit_cost' => '30000.0000']);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('sales', 0);
    }
}
