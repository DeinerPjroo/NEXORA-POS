<?php

use App\Domains\Cash\CashOperations;
use App\Domains\Cloud\CloudBilling;
use App\Domains\Cloud\CloudMultiFactor;
use App\Domains\Cloud\CloudOfflineAdministration;
use App\Domains\Cloud\CommercialWebsite;
use App\Domains\Cloud\OfflineOperationalContext;
use App\Domains\Customers\Memberships;
use App\Domains\Customers\SaveCoupon;
use App\Domains\Customers\SaveLoyaltyPolicy;
use App\Domains\Development\HistoricalSimulation;
use App\Domains\Development\IdentitySandbox\ResourceIdentities;
use App\Domains\Development\RestaurantSimulationPlan;
use App\Domains\Development\SimulationJournal;
use App\Domains\Employees\PlanEmployeeShift;
use App\Domains\Employees\RecordEmployeeAttendance;
use App\Domains\Employees\SaveCommissionPolicy;
use App\Domains\Identity\LocalEnrollment;
use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\LocalNetwork;
use App\Domains\Identity\LocalProvisioning;
use App\Domains\Identity\ManageEmployee;
use App\Domains\Identity\ManagePosTerminal;
use App\Domains\Identity\MultiFactor;
use App\Domains\Identity\OfflineLicenseLedger;
use App\Domains\Identity\PosTerminalBindings;
use App\Domains\Inventory\InventoryCosts;
use App\Domains\Inventory\InventoryOperations;
use App\Domains\Inventory\ResolveConsumption;
use App\Domains\Inventory\SaveRecipe;
use App\Domains\Kitchen\KitchenWorkflow;
use App\Domains\Orders\ChangeDeliveryItem;
use App\Domains\Orders\ChangeOrderState;
use App\Domains\Orders\CourierCollections;
use App\Domains\Orders\CreateOrder;
use App\Domains\Orders\SaveDeliveryDeadline;
use App\Domains\Orders\TransferCourierCash;
use App\Domains\Orders\UpdateOrderCustomer;
use App\Domains\Purchasing\CancelPurchaseOrder;
use App\Domains\Purchasing\CreatePurchaseOrder;
use App\Domains\Purchasing\ReceivePurchaseOrder;
use App\Domains\Purchasing\RecordSupplierCredit;
use App\Domains\Purchasing\RecordSupplierPayment;
use App\Domains\Purchasing\RecoverSupplierPayment;
use App\Domains\Purchasing\RegisterSupplierPayable;
use App\Domains\Purchasing\SaveSupplier;
use App\Domains\Sales\AddPayments;
use App\Domains\Sales\CollectCash;
use App\Domains\Sales\PartialRefund;
use App\Domains\Sales\PaymentVerificationService;
use App\Domains\Sales\RefundCash;
use App\Domains\Sales\ReviewPaymentBatch;
use App\Domains\Sales\SavePaymentMethod;
use App\Domains\Studio\ChangeStudioVersion;
use App\Domains\Studio\SavePosLayout;
use App\Domains\Tenancy\TenantContext;
use App\Http\Controllers\Cloud\CloudBillingController;
use App\Http\Controllers\Cloud\CloudBranchController;
use App\Http\Controllers\Cloud\CloudCompanyController;
use App\Http\Controllers\Cloud\CloudLicenseExceptionController;
use App\Http\Controllers\Cloud\CloudPlanController;
use App\Http\Controllers\Cloud\CloudSubscriptionController;
use App\Http\Controllers\Cloud\CommercialLeadController;
use App\Http\Controllers\Cloud\CommercialWebsiteController;
use App\Http\Controllers\PublicWebsiteController;
use App\Http\Controllers\SupportAuthorizationController;
use App\Http\Controllers\SupportController;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CloudUser;
use App\Models\Coupon;
use App\Models\CourierCollection;
use App\Models\Customer;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeShift;
use App\Models\InventoryConsumptionEntry;
use App\Models\InventoryItem;
use App\Models\InventoryLotReceipt;
use App\Models\KitchenTicket;
use App\Models\MembershipProgram;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\PaymentMethod;
use App\Models\PaymentVerificationRequest;
use App\Models\PosTerminal;
use App\Models\PurchaseOrder;
use App\Models\Recipe;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\SupplierPayment;
use App\Models\SupportAuthorization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
    require_once __DIR__.'/lib/NexoraDatabaseIdentity.php';
    NexoraDatabaseIdentity::inspect(DB::connection(), true);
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
    $input = json_decode(stream_get_contents(STDIN, getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') === '6-B4' ? 131072 : 4096), true, 512, JSON_THROW_ON_ERROR);
    $operation = $input['operation'] ?? 'mfa.challenge';
    if ($operation === 'offline.sale.payments') {
        if (getenv('NEXORA_OFFLINE_FINANCIAL_TEST') !== '6-B4-D') {
            throw new LogicException('No financial worker authority.');
        }
        config($input['settings']);
        $manifest = NexoraEvaluationDatabaseIdentity::runManifest(DB::getDatabaseName(), true);
        $pin = $manifest['financial_pins'][config('local_server.installation')] ?? null;
        $public = base64_decode($input['public_key'], true);
        if (! $pin || ! is_string($public) || ! hash_equals($pin['public_sha256'], hash('sha256', $public)) || $pin['tenant'] !== config('local_server.tenant') || $pin['branch'] !== config('local_server.branch') || $pin['boot'] !== config('local_server.boot_uuid')) {
            throw new LogicException('Financial worker pin mismatch.');
        }
        $actor = User::findOrFail($input['actor_id']);
        $ledger = new OfflineLicenseLedger(['financial-test-key' => $public]);
        $result = app(TenantContext::class)->run($actor->tenant_id, function () use ($actor, $ledger, $input) {
            Auth::guard('web')->setUser($actor);
            $sale = OfflineOperationalContext::forTest($actor, $ledger, fn () => app(AddPayments::class)->execute($actor, Sale::findOrFail($input['resource_id']), $input['data']));

            return ['accepted' => true, 'status' => 200, 'id' => $sale->id];
        });
    } elseif ($operation === 'local.commercial.receive') {
        if (getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') !== '6-B4') {
            throw new LogicException('Registered commercial worker only.');
        }
        config($input['settings']);
        $actor = User::findOrFail($input['actor_id']);
        $keys = array_map(fn ($key) => base64_decode($key, true), $input['public_keys']);
        $receipt = (new OfflineLicenseLedger($keys))->receive($actor, $input['manifest'], $input['operation_uuid']);
        $result = ['accepted' => true, 'status' => 200, 'receipt' => $receipt];
    } elseif ($operation === 'cloud.offline.allocate') {
        if (getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') !== '6-B4') {
            throw new LogicException('Registered commercial worker only.');
        }
        config(['offline_commercial.custody_provider' => 'experimental_encrypted_db', 'local_server.identity_experiment' => false]);
        $actor = CloudUser::findOrFail($input['actor_id']);
        Auth::guard('cloud')->setUser($actor);
        $r = Request::create('/api/v1/cloud/offline', 'POST');
        $r->setLaravelSession(app('session')->driver('array'));
        $r->session()->start();
        $r->session()->put('cloud.auth_version', $actor->auth_version);
        $r->session()->put('cloud.mfa_verified', $actor->auth_version);
        $receipt = app(CloudOfflineAdministration::class)->execute($r, 'allocation.configure', $input['tenant_id'], $input['data']);
        $result = ['accepted' => true, 'status' => 200, 'receipt' => $receipt];
    } elseif (in_array($operation, ['local.identity.issue', 'local.identity.authorize', 'local.provision.confirm', 'local.enrollment.complete'], true)) {
        config($input['settings']);
        $actor = User::findOrFail($input['actor_id']);
        $result = app(TenantContext::class)->run($actor->tenant_id, function () use ($actor, $input, $operation) {
            $identity = app(LocalIdentity::class);
            if ($operation === 'local.enrollment.complete') {
                $r = Request::create('/api/v1/local-network/enrollment/complete', 'POST', [], [LocalNetwork::COOKIE => $input['credential']]);
                $receipt = app(LocalEnrollment::class)->complete($r, $input['data']);

                return ['accepted' => true, 'status' => 200, 'receipt' => $receipt];
            }
            if ($operation === 'local.provision.confirm') {
                $receipt = app(LocalProvisioning::class)->confirm($actor, $input['operation_uuid'], $input['payload_hash']);

                return ['accepted' => true, 'status' => 200, 'receipt' => $receipt];
            }
            if ($operation === 'local.identity.issue') {
                $device = app(LocalNetwork::class)->device($input['credential']);
                $identity->issue($actor, $actor, $device, ['orders.view'], 3600);
            } else {
                $r = Request::create('/api/v1/orders', 'GET', [], [LocalNetwork::COOKIE => $input['credential']]);
                $r->setUserResolver(fn () => $actor);
                $r->setLaravelSession(app('session')->driver('array'));
                $r->session()->setId(str_repeat('a', 40));
                $r->session()->start();
                $identity->authorize($r);
            }

            return ['accepted' => true, 'status' => 200];
        });
    } elseif ($operation === 'sandbox.identity.assign') {
        $identities = app(ResourceIdentities::class);
        $uuid = $identities->assign((int) $input['tenant_id'], (int) $input['installation_id'], (int) $input['actor_id'], $input['resource_type'], (string) $input['resource_id'], $input['batch_uuid']);
        $generated = [];
        for ($n = 0; $n < 128; $n++) {
            $generated[] = $identities::uuid();
        }
        $result = ['accepted' => true, 'status' => 200, 'uuid' => $uuid, 'generated' => $generated];
    } elseif ($operation === 'commercial.inquiry') {
        app(PublicWebsiteController::class)->inquire(Request::create('/', 'POST', $input['data']), app(CommercialWebsite::class));
        $result = ['accepted' => true, 'status' => 202];
    } elseif ($operation === 'cloud.mfa.challenge') {
        $request = Request::create('/', 'POST', $input['data']);
        $request->setLaravelSession(app('session')->driver());
        $request->session()->put('cloud.mfa_pending', $input['pending']);
        $user = app(CloudMultiFactor::class)->challenge($request, $input['data']);
        $result = ['accepted' => $user !== null, 'status' => 200];
    } elseif ($operation === 'mfa.challenge') {
        $user = app(MultiFactor::class)->challenge($input['pending'], $input['data']);
        $result = ['accepted' => $user !== null, 'status' => $user ? 200 : 422];
    } elseif (in_array($operation, ['cloud.commercial.website', 'cloud.commercial.lead', 'cloud.support.write', 'cloud.billing.issue', 'cloud.billing.entry', 'cloud.access', 'cloud.branch.create', 'cloud.branch.state', 'cloud.plan.save', 'cloud.plan.state', 'cloud.subscription.create', 'cloud.subscription.renew', 'cloud.subscription.change', 'cloud.subscription.state', 'cloud.subscription.grace', 'cloud.license.exception'], true)) {
        $cloud = CloudUser::findOrFail($input['actor_id']);
        Auth::guard('cloud')->setUser($cloud);
        $request = Request::create('/', 'POST', $input['data']);
        $request->setLaravelSession(app('session')->driver());
        $request->session()->put('cloud.auth_version', $cloud->auth_version);
        if ($operation === 'cloud.commercial.website') {
            app(CommercialWebsiteController::class)->save($request, app(CommercialWebsite::class));
        } elseif ($operation === 'cloud.commercial.lead') {
            app(CommercialLeadController::class)->update($request, (string) $input['resource_id']);
        } elseif ($operation === 'cloud.support.write') {
            app(SupportController::class)->cloudUpdate($request, (string) $input['resource_id']);
        } elseif ($operation === 'cloud.billing.issue') {
            app(CloudBillingController::class)->issue($request, (string) $input['resource_id'], app(CloudBilling::class));
        } elseif ($operation === 'cloud.billing.entry') {
            app(CloudBillingController::class)->entry($request, (string) $input['company_id'], (string) $input['resource_id'], app(CloudBilling::class));
        } elseif ($operation === 'cloud.branch.create') {
            app(CloudBranchController::class)->store($request, (string) $input['resource_id']);
        } elseif ($operation === 'cloud.license.exception') {
            app(CloudLicenseExceptionController::class)->store($request, (string) $input['resource_id']);
        } elseif ($operation === 'cloud.subscription.grace') {
            app(CloudSubscriptionController::class)->grantGrace($request, (string) $input['resource_id']);
        } elseif ($operation === 'cloud.subscription.state') {
            app(CloudSubscriptionController::class)->state($request, (string) $input['resource_id']);
        } elseif ($operation === 'cloud.subscription.change') {
            app(CloudSubscriptionController::class)->changePlan($request, (string) $input['resource_id']);
        } elseif ($operation === 'cloud.subscription.renew') {
            app(CloudSubscriptionController::class)->renew($request, (string) $input['resource_id']);
        } elseif ($operation === 'cloud.subscription.create') {
            app(CloudSubscriptionController::class)->store($request, (string) $input['resource_id']);
        } elseif ($operation === 'cloud.plan.state') {
            app(CloudPlanController::class)->state($request, (string) $input['resource_id']);
        } elseif ($operation === 'cloud.plan.save') {
            app(CloudPlanController::class)->update($request, (string) $input['resource_id']);
        } elseif ($operation === 'cloud.branch.state') {
            app(CloudBranchController::class)->state($request, (string) $input['company_id'], (string) $input['resource_id']);
        } else {
            app(CloudCompanyController::class)->access($request, (string) $input['resource_id']);
        }
        $result = ['accepted' => true, 'status' => 200];
    } else {
        $actor = User::findOrFail($input['actor_id']);
        $result = app(TenantContext::class)->run($actor->tenant_id, function () use ($input, $operation, $actor) {
            Auth::guard('web')->setUser($actor);
            $resource = $input['resource_id'];
            $data = $input['data'];
            $model = match ($operation) {
                'support.authorization' => (function () use ($resource, $data) {
                    Auth::shouldUse('web');
                    $response = app(SupportAuthorizationController::class)->store(Request::create('/', 'POST', $data), (string) $resource);

                    return SupportAuthorization::findOrFail($response->getData()->data->id);
                })(),
                'simulation.journal' => (function () use ($actor, $data) {
                    $configuration = $data['configuration'];
                    $plan = app(RestaurantSimulationPlan::class)->build([
                        'tenant' => $configuration['tenant_id'], 'branch' => $configuration['branch_id'], 'from' => $configuration['from'], 'to' => $configuration['to'],
                        'seed' => $configuration['seed'], 'batch' => $configuration['batch'], 'daily_orders' => $configuration['daily_orders'],
                    ], $configuration['timezone'], HistoricalSimulation::realNow());

                    return app(HistoricalSimulation::class)->run($actor, $plan, CarbonImmutable::parse($data['historical_at']), function () use ($actor, $configuration) {
                        return app(SimulationJournal::class)->step('race.register', ['branch' => $configuration['branch_id']], function ($key) use ($actor, $configuration) {
                            usleep(200000);

                            return app(CashOperations::class)->createRegister($actor, ['branch_id' => $configuration['branch_id'], 'name' => 'SIMULADO race', 'code' => 'SIM-RACE', 'idempotency_key' => $key]);
                        });
                    });
                })(),
                'terminal.binding' => app(PosTerminalBindings::class)->execute($actor, PosTerminal::findOrFail($resource), $data),
                'terminal.save' => app(ManagePosTerminal::class)->execute($actor, $data, $resource ? PosTerminal::findOrFail($resource) : null),
                'employee.save' => app(ManageEmployee::class)->execute($actor, $data, $resource ? User::findOrFail($resource) : null),
                'payment.verification.create' => app(PaymentVerificationService::class)->create($actor, Order::findOrFail($resource), $data),
                'payment.review.batch' => app(ReviewPaymentBatch::class)->execute($actor, $data)->first(),
                'payment.verification.add' => (function () use ($actor, $resource, $data) {
                    $sale = Sale::findOrFail($resource);

                    return app(PaymentVerificationService::class)->create($actor, $sale->order, $data, $sale);
                })(),
                'payment.verification.resolve' => app(PaymentVerificationService::class)->resolve($actor, PaymentVerificationRequest::findOrFail($resource), $data),
                'sale.collect' => app(CollectCash::class)->execute($actor, Order::findOrFail($resource), $data),
                'sale.payments' => app(AddPayments::class)->execute($actor, Sale::findOrFail($resource), $data),
                'sale.refunds' => app(PartialRefund::class)->execute($actor, Sale::findOrFail($resource), $data),
                'sale.refund' => app(RefundCash::class)->execute($actor, Sale::findOrFail($resource), $data),
                'payment-method.update' => app(SavePaymentMethod::class)->update($actor, PaymentMethod::findOrFail($resource), $data),
                'cash.open' => app(CashOperations::class)->open($actor, CashRegister::findOrFail($resource), $data),
                'courier.cash' => app(TransferCourierCash::class)->execute($actor, (int) $resource, $data),
                'delivery.deadline' => app(SaveDeliveryDeadline::class)->execute($actor, $data),
                'loyalty.policy' => app(SaveLoyaltyPolicy::class)->execute($actor, $data),
                'commission.policy' => app(SaveCommissionPolicy::class)->execute($actor, $data),
                'attendance.enter' => app(RecordEmployeeAttendance::class)->enter($actor, $data),
                'attendance.leave' => app(RecordEmployeeAttendance::class)->leave($actor, EmployeeAttendance::findOrFail($resource), $data),
                'shift.create' => app(PlanEmployeeShift::class)->create($actor, $data),
                'shift.cancel' => app(PlanEmployeeShift::class)->cancel($actor, EmployeeShift::findOrFail($resource), $data),
                'supplier.recover' => app(RecoverSupplierPayment::class)->execute($actor, SupplierPayment::findOrFail($resource), $data),
                'supplier.credit' => app(RecordSupplierCredit::class)->execute($actor, SupplierPayable::findOrFail($resource), $data),
                'supplier.payment' => app(RecordSupplierPayment::class)->execute($actor, SupplierPayable::findOrFail($resource), $data),
                'cash.close' => app(CashOperations::class)->close($actor, CashSession::findOrFail($resource), $data),
                'purchase.payable' => app(RegisterSupplierPayable::class)->execute($actor, PurchaseOrder::findOrFail($resource), $data),
                'purchase.receive' => app(ReceivePurchaseOrder::class)->execute($actor, PurchaseOrder::findOrFail($resource), $data),
                'purchase.cancel' => app(CancelPurchaseOrder::class)->execute($actor, PurchaseOrder::findOrFail($resource), $data),
                'purchase.create' => app(CreatePurchaseOrder::class)->execute($actor, $data),
                'supplier.save' => app(SaveSupplier::class)->execute($actor, $data, $resource ? Supplier::findOrFail($resource) : null),
                'inventory.resolve' => app(ResolveConsumption::class)->execute($actor, InventoryConsumptionEntry::findOrFail($resource), $data),
                'inventory.move' => app(InventoryOperations::class)->move($actor, InventoryItem::findOrFail($resource), $data),
                'order.state' => app(ChangeOrderState::class)->execute($actor, Order::findOrFail($resource), $data),
                'kitchen.start' => app(KitchenWorkflow::class)->transition($actor, KitchenTicket::findOrFail($resource), $data),
                'inventory.cost' => app(InventoryCosts::class)->save($actor, InventoryItem::findOrFail($resource), $data),
                'recipe.save' => app(SaveRecipe::class)->execute($actor, $data, Recipe::findOrFail($resource)),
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
                'coupon.save' => app(SaveCoupon::class)->execute($actor, $data, $resource ? Coupon::findOrFail($resource) : null),
                'membership.program' => app(Memberships::class)->saveProgram($actor, $data, $resource ? MembershipProgram::findOrFail($resource) : null),
                'customer.membership' => app(Memberships::class)->record($actor, Customer::findOrFail($resource), $data),
                'order.customer' => app(UpdateOrderCustomer::class)->execute($actor, Order::findOrFail($resource), $data),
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
