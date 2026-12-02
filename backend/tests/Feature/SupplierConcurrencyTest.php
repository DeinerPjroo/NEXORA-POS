<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class SupplierConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_supplier_concurrent_codes_revisions_and_replays_are_serialized(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $actor = app(RegisterCompany::class)->execute(['company_name' => 'Proveedores SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'supplier-sql@example.test', 'password' => 'SeguraNexora123']);
        $data = ['revision' => 0, 'code' => 'PROV-01', 'name' => 'Proveedor', 'tax_id' => null, 'contact_name' => null, 'email' => null, 'phone' => null, 'address' => null, 'notes' => null, 'is_active' => true, 'reason' => 'Registro autorizado'];
        $job = ['operation' => 'supplier.save', 'actor_id' => $actor->id, 'resource_id' => 0];
        $results = $this->race([[...$job, 'data' => [...$data, 'idempotency_key' => (string) Str::uuid()]], [...$job, 'data' => [...$data, 'idempotency_key' => (string) Str::uuid()]]]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $winner = array_values(array_filter($results, fn ($r) => $r['accepted']))[0];
        $jobs = [];
        foreach (['Nombre A', 'Nombre B'] as $name) {
            $jobs[] = [...$job, 'resource_id' => $winner['id'], 'data' => [...$data, 'revision' => 1, 'name' => $name, 'idempotency_key' => (string) Str::uuid()]];
        }
        $results = $this->race($jobs);
        $accepted = array_column($results, 'accepted');
        $sorted = $accepted;
        sort($sorted);
        $this->assertSame([false, true], $sorted);
        $index = array_search(true, $accepted, true);
        $this->assertSame([true, true], array_column($this->race([$jobs[$index], $jobs[$index]]), 'accepted'));
        $this->assertDatabaseCount('suppliers', 1);
        $this->assertDatabaseHas('suppliers', ['revision' => 2, 'name' => $jobs[$index]['data']['name']]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
