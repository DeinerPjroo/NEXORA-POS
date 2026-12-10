<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\InventoryItem;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\SupplierPayable;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PayableExportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    private int $item;

    private int $unit;

    private array $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = $this->company('purchase@example.test');
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        [$this->branch, $this->item, $this->unit] = app(TenantContext::class)->run($this->owner->tenant_id, fn () => [Branch::firstOrFail()->id, InventoryItem::create(['name' => 'Harina', 'code' => 'HARINA', 'unit' => 'kg'])->id, InventoryItem::create(['name' => 'Cajas', 'code' => 'CAJA', 'unit' => 'unit'])->id]);
        $this->supplier = ['revision' => 0, 'code' => 'PROV', 'name' => 'Proveedor original', 'tax_id' => null, 'contact_name' => null, 'email' => null, 'phone' => null, 'address' => null, 'notes' => null, 'is_active' => true, 'reason' => 'Alta autorizada'];
        $this->supplier['id'] = $this->postJson('/api/v1/suppliers', [...$this->key(), ...$this->supplier])->assertCreated()->json('data.id');
    }

    private function company(string $email): User
    {
        return app(RegisterCompany::class)->execute(['company_name' => 'Compras', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => $email, 'password' => 'SeguraNexora123']);
    }

    private function key(): array
    {
        return ['idempotency_key' => (string) Str::uuid()];
    }

    private function draft(array $extra = []): array
    {
        return ['branch_id' => $this->branch, 'supplier_id' => $this->supplier['id'], 'supplier_revision' => 1, 'currency' => 'COP', 'reference' => 'COT-01', 'notes' => null, 'reason' => 'Compra cotizada autorizada', 'items' => [['inventory_item_id' => $this->item, 'quantity' => '0.1', 'unit_cost' => '0.05'], ['inventory_item_id' => $this->unit, 'quantity' => '1', 'unit_cost' => '0.005']], ...$extra];
    }

    private function supplierPaymentFixture(): array
    {
        [$order, $data] = $this->payableFixture();
        $payable = $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/payable', $data)->assertCreated()->json('data');
        [$register, $cash, $bank] = app(TenantContext::class)->run($this->owner->tenant_id, fn () => [CashRegister::create(['branch_id' => $this->branch, 'code' => 'PROV', 'name' => 'Caja proveedores', 'is_active' => true])->id, PaymentMethod::where('kind', 'cash')->firstOrFail()->id, PaymentMethod::create(['code' => 'BANK', 'name' => 'Transferencia', 'kind' => 'non_cash', 'is_active' => true])->id]);
        $session = $this->postJson('/api/v1/cash/registers/'.$register.'/open', [...$this->key(), 'currency' => 'COP', 'opening_amount' => '5000'])->assertCreated()->json('data');
        $body = [...$this->key(), 'revision' => 1, 'expected_due' => '1234.56', 'currency' => 'COP', 'amount' => '100.12', 'payment_method_id' => $cash, 'method_revision' => 1, 'cash_session_id' => $session['id'], 'cash_revision' => 1, 'reference' => null, 'reason' => 'Entrega fisica al proveedor', 'confirmed_payment' => true];

        return [$order, $payable, $body, $session, $bank];
    }

    private function creditBody(array $extra = []): array
    {
        return [...$this->key(), 'revision' => 1, 'expected_due' => '1234.56', 'currency' => 'COP', 'expected_timezone' => 'America/Bogota', 'document_number' => 'NC-001', 'document_date' => '2026-12-02', 'amount' => '234.44', 'reason' => 'Nota recibida del proveedor', 'confirmed_credit' => true, ...$extra];
    }

    private function recoveryBody(array $extra = []): array
    {
        return [...$this->key(), 'revision' => 2, 'expected_due' => '0', 'expected_recoverable' => '1234.56', 'currency' => 'COP', 'amount' => '100.12', 'reference' => null, 'reason' => 'Dinero realmente recibido del proveedor', 'confirmed_received' => true, ...$extra];
    }

    private function payableFixture(): array
    {
        [$order, $context] = $this->receivingFixture();
        $this->postJson('/api/v1/purchase-orders/'.$order['id'].'/receipts', $this->receivingBody($context, [$this->item => '0.04']))->assertCreated();

        return [$order, [...$this->key(), 'revision' => 2, 'currency' => 'COP', 'expected_timezone' => $context['timezone'], 'document_number' => 'FAC-001', 'document_date' => '2026-12-01', 'due_on' => '2026-12-31', 'amount' => '1234.56', 'confirmed_document' => true, 'reason' => 'Documento recibido y verificado']];
    }

    private function receivingFixture(): array
    {
        $order = $this->postJson('/api/v1/purchase-orders', [...$this->key(), ...$this->draft(), 'expected_base_total' => '0.02'])->assertCreated()->json('data');
        $context = $this->getJson('/api/v1/purchase-orders/'.$order['id'].'/receipt-context')->assertOk()->json('data');

        return [$order, $context];
    }

    private function receivingBody(array $context, array $quantities): array
    {
        $items = [];
        foreach ($context['lines'] as $line) {
            if (isset($quantities[$line['inventory_item_id']])) {
                $items[] = ['purchase_order_line_id' => $line['id'], 'quantity' => $quantities[$line['inventory_item_id']], 'expected_remaining' => $line['remaining_quantity'], 'stock_revision' => $line['stock_revision'], 'expected_stock_quantity' => $line['stock_quantity']];
            }
        }

        return [...$this->key(), 'revision' => $context['revision'], 'reference' => 'ENT-01', 'reason' => 'Recepcion fisica confirmada', 'confirmed_received' => true, 'accept_unassigned_stock' => true, 'items' => $items];
    }

    public function test_export_preserves_original_debt_credits_payments_and_recoveries_without_writes(): void
    {
        [$order,$payable,$payment,$session] = $this->supplierPaymentFixture();
        $base = '/api/v1/supplier-payables/'.$payable['id'];
        $paid = $this->postJson($base.'/payments', $payment)->assertCreated()->json('data');
        $this->postJson($base.'/credits', $this->creditBody(['revision' => 2, 'expected_due' => '1134.44']))->assertCreated();
        $this->postJson('/api/v1/supplier-payments/'.$paid['id'].'/recoveries', $this->recoveryBody(['revision' => 3, 'expected_due' => '900', 'expected_recoverable' => '100.12', 'amount' => '40', 'cash_session_id' => $session['id'], 'cash_revision' => 2]))->assertCreated();
        $audit = DB::table('audit_logs')->count();
        $cash = DB::table('cash_movements')->count();
        $stock = DB::table('inventory_movements')->count();
        $r = $this->getJson('/api/v1/supplier-payables/export?state=all')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('summary.0.amount', '1234.5600')->assertJsonPath('summary.0.credited', '234.4400')->assertJsonPath('summary.0.paid', '100.1200')->assertJsonPath('summary.0.recovered', '40.0000')->assertJsonPath('summary.0.net_paid', '60.1200')->assertJsonPath('summary.0.due', '900.0000')->json();
        $this->assertSame(['1234.5600', '234.4400', '100.1200', '40.0000', '60.1200', '900.0000'], array_slice($r['payable_rows'][0], 6, 6));
        $f = tempnam(sys_get_temp_dir(), 'payable-export-');
        file_put_contents($f, base64_decode($r['spreadsheet_base64'], true));
        try {
            $z = new \ZipArchive;
            $this->assertTrue($z->open($f));
            $this->assertStringContainsString('name="Cuentas por pagar"', $z->getFromName('xl/workbook.xml'));
            $this->assertStringNotContainsString('<f>', $z->getFromName('xl/worksheets/sheet1.xml'));
            $z->close();
        } finally {
            unlink($f);
        }
        $this->assertDatabaseCount('audit_logs', $audit);
        $this->assertDatabaseCount('cash_movements', $cash);
        $this->assertDatabaseCount('inventory_movements', $stock);
    }

    public function test_export_requires_costs_purchases_and_payables_with_tenant_and_branch_scope(): void
    {
        $this->supplierPaymentFixture();
        $url = '/api/v1/supplier-payables/export?state=all';
        $originalRole = $this->owner->role_id;
        foreach (['payables.view', 'catalog.costs', 'purchases.view'] as $denied) {
            $role = app(TenantContext::class)->run($this->owner->tenant_id, fn () => Role::create(['name' => 'Sin '.$denied, 'is_owner' => false]));
            $role->permissions()->attach(Permission::whereIn('key', array_diff(['payables.view', 'catalog.costs', 'purchases.view'], [$denied]))->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
            $this->owner->role_id = $role->id;
            $this->owner->save();
            $this->actingAs($this->owner->fresh());
            $this->getJson($url)->assertForbidden();
        }
        $this->actingAs($this->company('other-payable-export@example.test'));
        $this->getJson($url)->assertOk()->assertJsonPath('count', 0);
        $this->getJson($url.'&branch_id='.$this->branch)->assertNotFound();
        $this->owner->role_id = $originalRole;
        $this->owner->all_branches = false;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson($url)->assertOk()->assertJsonPath('count', 0);
    }

    public function test_export_ignores_page_and_keeps_all_currencies_and_recorded_overdue_dates(): void
    {
        [$order, $payable, $payment] = $this->supplierPaymentFixture();
        $this->postJson('/api/v1/supplier-payables/'.$payable['id'].'/payments', $payment)->assertCreated();
        app(TenantContext::class)->run($this->owner->tenant_id, function () use ($order, $payable) {
            $original = PurchaseOrder::findOrFail($order['id']);
            $document = SupplierPayable::findOrFail($payable['id']);
            for ($i = 0; $i < 21; $i++) {
                $copy = $original->replicate();
                $copy->created_at = $original->created_at;
                $copy->save();
                $bill = $document->replicate();
                $bill->created_at = $document->created_at;
                $bill->purchase_order_id = $copy->id;
                $bill->document_number = 'REPORTE-'.$i;
                $bill->document_key = hash('sha256', $bill->document_number);
                $bill->amount = '1.23';
                $bill->due_on = '2026-12-01';
                $bill->timezone = 'America/Bogota';
                $bill->save();
            }
            $copy = $original->replicate();
            $copy->created_at = $original->created_at;
            $copy->save();
            $bill = $document->replicate();
            $bill->created_at = $document->created_at;
            $bill->purchase_order_id = $copy->id;
            $bill->document_number = 'USD-HIST';
            $bill->document_key = hash('sha256', $bill->document_number);
            $bill->currency = 'USD';
            $bill->amount = '2.34';
            $bill->due_on = '2026-12-01';
            $bill->timezone = 'Pacific/Honolulu';
            $bill->save();
        });
        $this->travelTo(CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'));
        $url = '/api/v1/supplier-payables/export?state=all&page=2';
        $this->getJson($url)->assertOk()->assertJsonPath('count', 23)->assertJsonCount(23, 'payable_rows')->assertJsonPath('summary.0.currency', 'COP')->assertJsonPath('summary.0.due', '1160.2700')->assertJsonPath('summary.1.currency', 'USD')->assertJsonPath('summary.1.due', '2.3400');
        $this->getJson('/api/v1/supplier-payables/export?search=reporte-20')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('summary.0.due', '1.2300');
        $this->travelTo(CarbonImmutable::parse('2026-12-02 06:00:00', 'UTC'));
        $this->getJson('/api/v1/supplier-payables/export?state=overdue')->assertOk()->assertJsonPath('count',21)->assertJsonCount(1,'summary');
        $this->travelBack();
    }
}
