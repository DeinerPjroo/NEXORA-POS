<?php

namespace Tests\Feature;

use App\Domains\Cash\CashOperations;
use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Cloud\CloudLicense;
use App\Domains\Cloud\OfflineOperationalContext;
use App\Domains\Identity\ManagePosTerminal;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Kitchen\KitchenWorkflow;
use App\Domains\Orders\CreateOrder;
use App\Domains\Orders\TransferCourierCash;
use App\Domains\Purchasing\CreatePurchaseOrder;
use App\Domains\Purchasing\ReceivePurchaseOrder;
use App\Domains\Purchasing\RecordSupplierPayment;
use App\Domains\Purchasing\RegisterSupplierPayable;
use App\Domains\Sales\AddPayments;
use App\Domains\Sales\CollectCash;
use App\Domains\Sales\PartialRefund;
use App\Domains\Sales\SaleBalance;
use App\Domains\Tenancy\TenantContext;
use App\Models\CashRegister;
use App\Models\CourierCashAccount;
use App\Models\IdempotencyRecord;
use App\Models\InventoryBalance;
use App\Models\InventoryItem;
use App\Models\KitchenRoute;
use App\Models\KitchenStation;
use App\Models\KitchenTicket;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\OfflineOperationalFixture;
use Tests\TestCase;

final class OfflineOperationalIntegrationTest extends TestCase
{
    use OfflineOperationalFixture;

    private function rejected(callable $fn, int $status): void
    {
        try {
            $fn();
            $this->fail('Expected restriction');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status, $e->getStatusCode());
        } catch (AuthorizationException $e) {
            $this->assertSame(403, $status);
        } catch (ValidationException $e) {
            $this->assertSame(422, $status);
        } catch (ModelNotFoundException $e) {
            $this->assertSame(404, $status);
        }
    }

    public function test_expiry_preserves_exact_obligation_payments_tips_refunds_replay_and_cash_close(): void
    {
        $f = $this->fixture(4);
        $this->scope($f, function () use ($f) {
            $u = $f['u'];
            $order = app(CreateOrder::class)->execute($u, $this->orderData($f));
            $unpaid = app(CreateOrder::class)->execute($u, $this->orderData($f));
            $cash = app(CashOperations::class)->open($u, CashRegister::firstOrFail(), $this->key(['opening_amount' => '1000.00', 'currency' => 'COP']));
            $this->assertNotNull(IdempotencyRecord::where('resource_type', $order::class)->where('resource_id', $order->id)->first()->offline_commercial_context);
            $data = $this->key(['cash_session_id' => $cash->id, 'cash_revision' => $cash->revision, 'order_revision' => $order->revision, 'settings_revision' => 1, 'discount_amount' => '0', 'tip_amount' => '10', 'tip_confirmed' => true, 'tip_allocation_enabled' => true, 'tip_allocation_amount' => '4', 'payment_amount' => '40', 'expected_total' => '110.00', 'received_amount' => '40']);
            $this->rejected(fn () => app(CollectCash::class)->execute($u, $order, [...$data, 'received_amount' => '39']), 422);
            $this->assertSame(0, Sale::where('order_id', $order->id)->count());
            $this->assertSame('1000.0000', $cash->fresh()->expected_amount);
            $sale = app(CollectCash::class)->execute($u, $order, $data);
            $this->assertSame('partially_paid', $sale->status);
            while (time() < $f['claims']['expires_at']) {
                usleep(100000);
            }
            $this->assertSame('expired', CloudLicense::forCompany($u->tenant_id)['coverage_state']);
            $this->rejected(fn () => app(CreateOrder::class)->execute($u, $this->orderData($f)), 409);
            $this->rejected(fn () => app(CreateOrder::class)->execute($u, $this->orderData($f, ['append_order_id' => $unpaid->id, 'order_revision' => 1])), 409);
            CloudEntitlements::assertModules($u->tenant_id, ['analytics']);
            $this->assertSame($sale->id, app(CollectCash::class)->execute($u, $order, $data)->id);
            $cash->refresh();
            $payUnpaid = $this->key([...$data, 'idempotency_key' => (string) Str::uuid(), 'cash_revision' => $cash->revision, 'order_revision' => $unpaid->revision, 'tip_amount' => '0', 'tip_allocation_amount' => '0', 'payment_amount' => '100', 'expected_total' => '100', 'received_amount' => '100']);
            $this->rejected(fn () => app(CollectCash::class)->execute($u, $unpaid, [...$payUnpaid, 'tip_amount' => '10', 'expected_total' => '110']), 409);
            $this->assertSame('100.0000', app(CollectCash::class)->execute($u, $unpaid, $payUnpaid)->total);
            $cash->refresh();
            $add = $this->key(['sale_revision' => $sale->revision, 'expected_balance' => '70.00', 'cash_session_id' => $cash->id, 'cash_revision' => $cash->revision, 'payments' => [['payment_method_id' => 1, 'method_revision' => 1, 'amount' => '30.00', 'received_amount' => '30', 'tip_allocation_amount' => '3'], ['payment_method_id' => $f['transfer']->id, 'method_revision' => 1, 'amount' => '40.00', 'received_amount' => '40.00', 'reference' => 'SIMULADO no confirmacion bancaria', 'tip_allocation_amount' => '3']]]);
            $sale = app(AddPayments::class)->execute($u, $sale, $add);
            $this->assertSame('paid', $sale->status);
            $this->assertSame(3, $sale->payments()->count());
            $this->assertSame($sale->id, app(AddPayments::class)->execute($u, $sale, $add)->id);
            $cash->refresh();
            $p = $sale->payments()->where('method_kind', 'cash')->firstOrFail();
            $refund = $this->key(['sale_revision' => $sale->revision, 'expected_refundable' => '110.00', 'cash_session_id' => $cash->id, 'cash_revision' => $cash->revision, 'reason' => 'SIMULADO devolucion original', 'refunds' => [['payment_id' => $p->id, 'amount' => '5', 'tip_allocation_amount' => '1']]]);
            $sale = app(PartialRefund::class)->execute($u, $sale, $refund);
            $this->assertSame($sale->id, app(PartialRefund::class)->execute($u, $sale, $refund)->id);
            $this->assertSame('110.0000', $sale->total);
            $this->assertSame('105.0000', app(SaleBalance::class)->amounts($sale)['net_paid_amount']);
            $this->assertSame('1.0000', $sale->refunds()->first()->tip_allocation_amount);
            $cash->refresh();
            $this->assertSame('1165.0000', $cash->expected_amount);
            $close = $this->key(['revision' => $cash->revision, 'counted_amount' => '1165.00', 'closing_note' => 'SIMULADO cierre tras vencimiento']);
            $closed = app(CashOperations::class)->close($u, $cash, $close);
            $this->assertSame('0.0000', $closed->difference);
            $this->assertSame(1, Sale::where('order_id', $order->id)->count());
            $now = now()->timestamp;
            $this->signed($f, ['revision' => 2, 'issued_at' => $now, 'not_before' => $now, 'expires_at' => $now + 3600, 'offline_deadline' => $now + 3600]);
            $this->assertSame('110.0000', $sale->fresh()->total);
            $this->assertSame(2, Sale::count());
        });
        $this->assertFalse(OfflineOperationalContext::financialAuthority());
    }

    public function test_renewal_module_permissions_budgets_security_and_rollback_are_not_bypassed(): void
    {
        $f = $this->fixture();
        $this->scope($f, function () use ($f) {
            $old = (array) DB::table('offline_commercial_bindings')->where('installation_uuid', $f['binding']['installation_uuid'])->first();
            $this->rejected(fn () => CloudEntitlements::assertModuleChange($f['u']->tenant_id, 'studio'), 403);
            $t = app(ManagePosTerminal::class)->execute($f['u'], $this->key(['name' => 'SIMULADO terminal1', 'code' => 'one', 'branch_id' => $f['branch'], 'revision' => 0, 'is_active' => true]));
            $this->assertNotNull($t->id);
            $this->rejected(fn () => app(ManagePosTerminal::class)->execute($f['u'], $this->key(['name' => 'SIMULADO terminal2', 'code' => 'two', 'branch_id' => $f['branch'], 'revision' => 0, 'is_active' => true])), 409);
            $this->assertTrue(OfflineOperationalContext::financialAuthority());
            $this->signed($f, ['revision' => 2, 'status' => 'revoked', 'modules' => [], 'payment_capabilities' => [], 'budgets' => array_fill_keys(array_keys($f['claims']['budgets']), 0)]);
            $this->rejected(fn () => app(CreateOrder::class)->execute($f['u'], $this->orderData($f)), 423);
            $this->signed($f, ['revision' => 3]);
            $order = app(CreateOrder::class)->execute($f['u'], $this->orderData($f));
            $this->assertNotNull($order->id);
            DB::table('offline_commercial_receipts')->where('installation_uuid', $f['binding']['installation_uuid'])->where('revision', '>', 1)->delete();
            DB::table('offline_commercial_bindings')->where('installation_uuid', $f['binding']['installation_uuid'])->update($old);
            $this->rejected(fn () => app(CreateOrder::class)->execute($f['u'], $this->orderData($f)), 423);
            $this->signed($f, ['revision' => 3]);
            $file = glob(\NexoraEvaluationDatabaseIdentity::ROOT.'/runs/'.DB::getDatabaseName().'.commercial/'.$f['binding']['installation_uuid'].'/3-*.jws')[0];
            rename($file, $file.'.evidence-held');
            try {
                $this->rejected(fn () => app(CreateOrder::class)->execute($f['u'], $this->orderData($f)), 423);
            } finally {
                rename($file.'.evidence-held', $file);
            }
            try {
                $this->signed($f, ['revision' => 1]);
                $this->fail('Old revision accepted');
            } catch (\DomainException $e) {
                $this->assertTrue(true);
            }
            DB::connection('local_identity_clock')->table('local_identity_clocks')->where('installation_uuid', $f['binding']['installation_uuid'])->update(['quarantined' => true]);
            $this->rejected(fn () => app(CreateOrder::class)->execute($f['u'], $this->orderData($f)), 423);
        });
    }

    public function test_previous_kitchen_ticket_and_purchase_payable_finish_without_new_obligations(): void
    {
        $f = $this->fixture(4);
        $this->scope($f, function () use ($f) {
            $u = $f['u'];
            $station = new KitchenStation(['name' => 'SIMULADO cocina', 'color' => '#1769CB', 'target_minutes' => 10, 'is_active' => true]);
            $station->branch_id = $f['branch'];
            $station->save();
            KitchenRoute::create(['branch_id' => $f['branch'], 'product_id' => $f['product']->id, 'kitchen_station_id' => $station->id, 'is_active' => true, 'revision' => 1]);
            $order = app(CreateOrder::class)->execute($u, $this->orderData($f));
            app(KitchenWorkflow::class)->dispatch($u, $order, $this->key(['order_revision' => $order->revision]));
            $ticket = KitchenTicket::where('order_id', $order->id)->firstOrFail();
            $supplier = Supplier::create(['code' => 'LAB', 'name' => 'SIMULADO proveedor', 'is_active' => true]);
            $supplier->refresh();
            $item = InventoryItem::create(['name' => 'SIMULADO harina', 'code' => 'LAB', 'unit' => 'kg']);
            $draft = $this->key(['branch_id' => $f['branch'], 'supplier_id' => $supplier->id, 'supplier_revision' => $supplier->revision, 'currency' => 'COP', 'reference' => 'SIMULADO compra', 'notes' => null, 'reason' => 'SIMULADO compromiso previo', 'items' => [['inventory_item_id' => $item->id, 'quantity' => '2', 'unit_cost' => '5']], 'expected_base_total' => '10']);
            $purchase = app(CreatePurchaseOrder::class)->execute($u, $draft);
            $purchase->refresh();
            $cash = app(CashOperations::class)->open($u, CashRegister::firstOrFail(), $this->key(['opening_amount' => '100', 'currency' => 'COP']));
            while (time() < $f['claims']['expires_at']) {
                usleep(100000);
            }
            foreach (['preparing', 'ready', 'delivered'] as $state) {
                $ticket = app(KitchenWorkflow::class)->transition($u, $ticket, $this->key(['revision' => $ticket->revision, 'status' => $state]));
            }
            $this->assertSame('delivered', $ticket->status);
            $this->rejected(fn () => app(CreatePurchaseOrder::class)->execute($u, $this->key([...$draft, 'idempotency_key' => (string) Str::uuid()])), 409);
            $line = $purchase->lines()->firstOrFail();
            $receive = $this->key(['revision' => $purchase->state_revision, 'reference' => 'SIMULADO ingreso', 'reason' => 'SIMULADO recepcion comprometida', 'confirmed_received' => true, 'accept_unassigned_stock' => true, 'items' => [['purchase_order_line_id' => $line->id, 'quantity' => '2', 'expected_remaining' => '2', 'stock_revision' => 0, 'expected_stock_quantity' => '0']]]);
            app(ReceivePurchaseOrder::class)->execute($u, $purchase, $receive);
            $purchase->refresh();
            $payable = app(RegisterSupplierPayable::class)->execute($u, $purchase, $this->key(['revision' => $purchase->state_revision, 'currency' => 'COP', 'expected_timezone' => $u->tenant->timezone, 'confirmed_document' => true, 'amount' => '10', 'document_date' => now()->toDateString(), 'due_on' => now()->toDateString(), 'document_number' => 'SIMULADO-1', 'reason' => 'SIMULADO cuenta original']));
            $pay = $this->key(['revision' => 1, 'expected_due' => '10', 'currency' => 'COP', 'amount' => '10', 'confirmed_payment' => true, 'payment_method_id' => PaymentMethod::where('kind', 'cash')->firstOrFail()->id, 'method_revision' => 1, 'cash_session_id' => $cash->id, 'cash_revision' => $cash->revision, 'reason' => 'SIMULADO abono proveedor']);
            $payment = app(RecordSupplierPayment::class)->execute($u, $payable, $pay);
            $this->assertSame($payment->id, app(RecordSupplierPayment::class)->execute($u, $payable, $pay)->id);
            $this->assertSame('2.0000', InventoryBalance::where('inventory_item_id', $item->id)->firstOrFail()->quantity);
            $this->assertSame('90.0000', $cash->fresh()->expected_amount);
        });
    }

    public function test_permissions_tenant_scope_and_explicit_authority_are_required(): void
    {
        $f = $this->fixture();
        app(TenantContext::class)->run($f['u']->tenant_id, fn () => $this->rejected(fn () => app(CreateOrder::class)->execute($f['u'], $this->orderData($f)), 403));
        config(['local_server.identity_experiment' => false]);
        $other = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO otra empresa', 'business_type' => 'restaurant', 'branch_name' => 'Otra', 'name' => 'Otra', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-Other-923!']);
        $otherBranch = (int) DB::table('branches')->where('tenant_id', $other->tenant_id)->value('id');
        config($f['settings']);
        $this->scope($f, function () use ($f, $otherBranch) {
            $this->rejected(fn () => app(CreateOrder::class)->execute($f['u'], $this->orderData($f, ['branch_id' => $otherBranch])), 404);
            $role = Role::create(['name' => 'SIMULADO sin permisos']);
            $employee = new User(['name' => 'Empleado prueba', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-Employee-923!']);
            $employee->forceFill(['tenant_id' => $f['u']->tenant_id, 'role_id' => $role->id, 'is_active' => true, 'all_branches' => true])->save();
            $this->actingAs($employee);
            try {
                $this->rejected(fn () => app(CreateOrder::class)->execute($employee, $this->orderData($f)), 403);
            } finally {
                $this->actingAs($f['u']);
            }
            $this->assertSame(0, Order::count());
        });
        $this->assertFalse(OfflineOperationalContext::financialAuthority());
    }

    public function test_scheduled_window_web_and_permanent_restrictions_remain_effective(): void
    {
        $f = $this->fixture();
        $this->scope($f, function () use ($f) {
            $now = time();
            foreach ([
                ['revision' => 2, 'issued_at' => $now + 60, 'not_before' => $now + 60, 'offline_deadline' => $now + 3600],
                ['revision' => 3, 'issued_at' => $now - 86400, 'not_before' => $now - 86400, 'offline_deadline' => $now - 1],
                ['revision' => 4, 'deployment' => 'web'],
                ['revision' => 5, 'deployment' => 'local_permanent', 'entitlement_kind' => 'permanent', 'expires_at' => null],
            ] as $changes) {
                $this->signed($f, $changes);
                $state = $f['ledger']->authorizedSnapshot($f['u']);
                $this->assertContains($state['status'], ['scheduled', 'offline_expired', 'web_only', 'permanent_not_enabled']);
                $this->rejected(fn () => app(CreateOrder::class)->execute($f['u'], $this->orderData($f)), $changes['revision'] < 4 ? 409 : 423);
            }
            $this->assertSame(0, Order::count());
        });
    }

    public function test_courier_funds_can_be_returned_but_not_advanced_after_expiry(): void
    {
        $f = $this->fixture(4);
        $this->scope($f, function () use ($f) {
            $role = Role::where('name', 'Repartidor')->firstOrFail();
            $courier = new User(['name' => 'SIMULADO repartidor', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-Courier-923!']);
            $courier->forceFill(['tenant_id' => $f['u']->tenant_id, 'role_id' => $role->id, 'all_branches' => true, 'is_active' => true])->save();
            $cash = app(CashOperations::class)->open($f['u'], CashRegister::firstOrFail(), $this->key(['opening_amount' => '100', 'currency' => 'COP']));
            $advance = $this->key(['branch_id' => $f['branch'], 'kind' => 'advance', 'confirmed_handover' => true, 'account_revision' => 0, 'expected_balance' => '0', 'amount' => '20', 'cash_session_id' => $cash->id, 'cash_revision' => $cash->revision, 'reason' => 'SIMULADO fondo previo']);
            app(TransferCourierCash::class)->execute($f['u'], $courier->id, $advance);
            while (time() < $f['claims']['expires_at']) {
                usleep(100000);
            }
            $cash->refresh();
            $data = $this->key([...$advance, 'idempotency_key' => (string) Str::uuid(), 'account_revision' => 1, 'expected_balance' => '20', 'cash_revision' => $cash->revision]);
            $this->rejected(fn () => app(TransferCourierCash::class)->execute($f['u'], $courier->id, $data), 409);
            $return = [...$data, 'kind' => 'return'];
            $transfer = app(TransferCourierCash::class)->execute($f['u'], $courier->id, $return);
            $this->assertSame($transfer->id, app(TransferCourierCash::class)->execute($f['u'], $courier->id, $return)->id);
            $this->assertSame('0.0000', CourierCashAccount::where('courier_id', $courier->id)->firstOrFail()->balance);
            $this->assertSame('100.0000', $cash->fresh()->expected_amount);
        });
    }
}
