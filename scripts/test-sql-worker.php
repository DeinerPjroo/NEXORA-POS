<?php

use App\Domains\Cash\CashOperations;
use App\Domains\Identity\MultiFactor;
use App\Domains\Inventory\InventoryOperations;
use App\Domains\Orders\ChangeDeliveryItem;
use App\Domains\Orders\CourierCollections;
use App\Domains\Orders\CreateOrder;
use App\Domains\Orders\SaveDeliveryDeadline;
use App\Domains\Orders\TransferCourierCash;
use App\Domains\Sales\AddPayments;
use App\Domains\Sales\CollectCash;
use App\Domains\Sales\PartialRefund;
use App\Domains\Studio\ChangeStudioVersion;
use App\Domains\Studio\SavePosLayout;
use App\Domains\Tenancy\TenantContext;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CourierCollection;
use App\Models\InventoryItem;
use App\Models\InventoryLotReceipt;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// Worker de concurrencia SQL: jamás permite la base de trabajo ni imprime credenciales.
$database = getenv('DB_DATABASE');
if (PHP_SAPI !== 'cli' || getenv('NEXORA_SQL_TEST_WORKER') !== '1' || ! is_string($database)
    || ! preg_match('/^nexora_test_[a-f0-9]{16}$/D', $database) || getenv('NEXORA_ISOLATED_DATABASE') !== $database
    || ! in_array(getenv('DB_CONNECTION'), ['mysql', 'mariadb'], true) || getenv('DB_URL')) {
    fwrite(STDERR, "Worker rechazado: exige esquema SQL aislado y marca explícita.\n");
    exit(2);
}
require __DIR__.'/../backend/vendor/autoload.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
if ($app->configurationIsCached()) {
    exit(2);
}
$app->make(Kernel::class)->bootstrap();
if (! in_array(config('database.default'), ['mysql', 'mariadb'], true)
    || config('database.connections.'.config('database.default').'.database') !== $database
    || config('database.connections.'.config('database.default').'.url')) {
    exit(2);
}
try {
    $barrier = realpath((string) getenv('NEXORA_SQL_BARRIER'));
    $runtime = realpath(__DIR__.'/../.runtime');
    $participant = getenv('NEXORA_SQL_PARTICIPANT');
    if (! $barrier || ! $runtime || dirname($barrier) !== $runtime || ! preg_match('/^sql-race-[a-f0-9]{16}$/D', basename($barrier))
        || ! is_string($participant) || ! preg_match('/^[0-9]{1,2}$/D', $participant)) {
        throw new LogicException('La barrera de prueba no es válida.');
    }
    file_put_contents($barrier.DIRECTORY_SEPARATOR.'ready-'.$participant, '1');
    $deadline = microtime(true) + 10;
    while (! is_file($barrier.DIRECTORY_SEPARATOR.'go')) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('La barrera de prueba venció.');
        }
        usleep(10000);
    }
    $input = json_decode(stream_get_contents(STDIN, 4096), true, 512, JSON_THROW_ON_ERROR);
    $operation = $input['operation'] ?? 'mfa.challenge';
    if ($operation === 'mfa.challenge') {
        $user = app(MultiFactor::class)->challenge($input['pending'], $input['data']);
        $result = ['accepted' => $user !== null, 'status' => $user ? 200 : 422];
    } else {
        $actor = User::findOrFail($input['actor_id']);
        $result = app(TenantContext::class)->run($actor->tenant_id, function () use ($input, $operation, $actor) {
            Auth::guard('web')->setUser($actor);
            $resource = $input['resource_id'];
            $data = $input['data'];
            $model = match ($operation) {
                'sale.collect' => app(CollectCash::class)->execute($actor, Order::findOrFail($resource), $data),
                'sale.payments' => app(AddPayments::class)->execute($actor, Sale::findOrFail($resource), $data),
                'sale.refunds' => app(PartialRefund::class)->execute($actor, Sale::findOrFail($resource), $data),
                'cash.open' => app(CashOperations::class)->open($actor, CashRegister::findOrFail($resource), $data),
                'courier.cash' => app(TransferCourierCash::class)->execute($actor, (int) $resource, $data),
                'delivery.deadline' => app(SaveDeliveryDeadline::class)->execute($actor, $data),
                'loyalty.policy' => app(\App\Domains\Customers\SaveLoyaltyPolicy::class)->execute($actor, $data),
                'commission.policy' => app(\App\Domains\Employees\SaveCommissionPolicy::class)->execute($actor, $data),
                'attendance.enter' => app(\App\Domains\Employees\RecordEmployeeAttendance::class)->enter($actor, $data),
                'attendance.leave' => app(\App\Domains\Employees\RecordEmployeeAttendance::class)->leave($actor, \App\Models\EmployeeAttendance::findOrFail($resource), $data),
                'shift.create' => app(\App\Domains\Employees\PlanEmployeeShift::class)->create($actor, $data),
                'shift.cancel' => app(\App\Domains\Employees\PlanEmployeeShift::class)->cancel($actor, \App\Models\EmployeeShift::findOrFail($resource), $data),
                'supplier.recover' => app(\App\Domains\Purchasing\RecoverSupplierPayment::class)->execute($actor, \App\Models\SupplierPayment::findOrFail($resource), $data),
                'supplier.credit' => app(\App\Domains\Purchasing\RecordSupplierCredit::class)->execute($actor, \App\Models\SupplierPayable::findOrFail($resource), $data),
                'supplier.payment' => app(\App\Domains\Purchasing\RecordSupplierPayment::class)->execute($actor, \App\Models\SupplierPayable::findOrFail($resource), $data),
                'cash.close' => app(CashOperations::class)->close($actor, CashSession::findOrFail($resource), $data),
                'purchase.payable' => app(\App\Domains\Purchasing\RegisterSupplierPayable::class)->execute($actor, \App\Models\PurchaseOrder::findOrFail($resource), $data),
                'purchase.receive' => app(\App\Domains\Purchasing\ReceivePurchaseOrder::class)->execute($actor, \App\Models\PurchaseOrder::findOrFail($resource), $data),
                'purchase.cancel' => app(\App\Domains\Purchasing\CancelPurchaseOrder::class)->execute($actor, \App\Models\PurchaseOrder::findOrFail($resource), $data),
                'purchase.create' => app(\App\Domains\Purchasing\CreatePurchaseOrder::class)->execute($actor, $data),
                'supplier.save' => app(\App\Domains\Purchasing\SaveSupplier::class)->execute($actor, $data, $resource ? \App\Models\Supplier::findOrFail($resource) : null),
                'inventory.resolve' => app(\App\Domains\Inventory\ResolveConsumption::class)->execute($actor, \App\Models\InventoryConsumptionEntry::findOrFail($resource), $data),
                'inventory.move' => app(InventoryOperations::class)->move($actor, InventoryItem::findOrFail($resource), $data),
                'order.state' => app(\App\Domains\Orders\ChangeOrderState::class)->execute($actor, Order::findOrFail($resource), $data),
                'kitchen.start' => app(\App\Domains\Kitchen\KitchenWorkflow::class)->transition($actor, \App\Models\KitchenTicket::findOrFail($resource), $data),
                'inventory.cost' => app(\App\Domains\Inventory\InventoryCosts::class)->save($actor, InventoryItem::findOrFail($resource), $data),
                'recipe.save' => app(\App\Domains\Inventory\SaveRecipe::class)->execute($actor, $data, \App\Models\Recipe::findOrFail($resource)),
                'inventory.transfer' => app(InventoryOperations::class)->transfer($actor, InventoryItem::findOrFail($resource), $data),
                'inventory.count' => app(InventoryOperations::class)->count($actor, InventoryItem::findOrFail($resource), $data),
                'inventory.lot.receive' => app(InventoryOperations::class)->receiveLot($actor, InventoryItem::findOrFail($resource), $data),
                'inventory.lot.allocate' => app(InventoryOperations::class)->lotStock($actor, InventoryLotReceipt::findOrFail($resource), $data),
                'inventory.lot.transfer' => app(InventoryOperations::class)->transfer($actor, InventoryItem::findOrFail(InventoryLotReceipt::findOrFail($resource)->inventory_item_id), $data, InventoryLotReceipt::findOrFail($resource)),
                'inventory.lot.count' => app(InventoryOperations::class)->count($actor, InventoryItem::findOrFail(InventoryLotReceipt::findOrFail($resource)->inventory_item_id), $data, InventoryLotReceipt::findOrFail($resource)),
                'inventory.lot.withdraw' => app(InventoryOperations::class)->lotStock($actor, InventoryLotReceipt::findOrFail($resource), $data, true),
                'courier.collect' => app(CollectCash::class)->execute($actor, Order::findOrFail(OrderDelivery::findOrFail($resource)->order_id), [...$data, 'discount_amount' => '0'], (int) $resource),
                'courier.settle' => app(CourierCollections::class)->settle($actor, CourierCollection::findOrFail($resource), $data),
                'courier.refund' => app(PartialRefund::class)->execute($actor, CourierCollection::findOrFail($resource)->sale, $data, (int) $resource),
                'order.append' => app(CreateOrder::class)->execute($actor, $data),
                'order.item.change' => app(ChangeDeliveryItem::class)->execute($actor, Order::findOrFail($resource), $data),
                'studio.save' => app(SavePosLayout::class)->execute($actor, $data),
                'studio.publish' => app(SavePosLayout::class)->execute($actor, $data, true),
                'studio.restore' => app(ChangeStudioVersion::class)->execute($actor, $data),
                default => throw new LogicException('Operación de prueba no permitida.'),
            };

            return ['accepted' => true, 'status' => 200, 'id' => $model->id];
        });
    }
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (ValidationException $failure) {
    echo json_encode(['accepted' => false, 'status' => 422], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (AuthorizationException $failure) {
    echo json_encode(['accepted' => false, 'status' => $failure->status() ?? 403], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (ModelNotFoundException $failure) {
    echo json_encode(['accepted' => false, 'status' => 404], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (HttpExceptionInterface $failure) {
    echo json_encode(['accepted' => false, 'status' => $failure->getStatusCode()], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $failure) {
    fwrite(STDERR, get_class($failure).PHP_EOL);
    exit(1);
}
