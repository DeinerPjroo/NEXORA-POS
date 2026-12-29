<?php

use App\Domains\Cash\CashOperations;
use App\Domains\Cloud\OfflineOperationAccess;
use App\Domains\Cloud\OfflineOperationalContext;
use App\Domains\Identity\OfflineRuntimeLicense;
use App\Domains\Identity\RuntimeCommercialGuard;
use App\Domains\Kitchen\KitchenWorkflow;
use App\Domains\Orders\CreateOrder;
use App\Domains\Sales\AddPayments;
use App\Domains\Sales\CollectCash;
use App\Domains\Sales\PartialRefund;
use App\Domains\Sales\SaleBalance;
use App\Domains\Tenancy\TenantContext;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\KitchenRoute;
use App\Models\KitchenStation;
use App\Models\KitchenTicket;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\SalesSetting;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

if (PHP_SAPI !== 'cli' || getenv('NEXORA_OFFLINE_FINANCIAL_TEST') !== '6-B4-D') {
    exit(1);
}
require_once __DIR__.'/../scripts/lib/B4Supervision.php';
if ((B4Supervision::assertRunning('financial-php')['kind'] ?? '') !== 'integrated') {
    throw new RuntimeException('Integrated financial supervision required');
}
B4Supervision::assertStorage();
$root = realpath($argv[1]);
require $root.'/backend/vendor/autoload.php';
$app = require $root.'/backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
RuntimeCommercialGuard::check();
$u = User::where('tenant_id', config('local_server.tenant'))->findOrFail((int) $argv[2]);
Auth::setUser($u);
$check = static function (bool $ok, string $label): void {
    file_put_contents($GLOBALS['root'].'/financial-checks.private.jsonl', json_encode(['at' => gmdate('c'), 'check' => $label, 'passed' => $ok])."\n", FILE_APPEND);
    if (! $ok) {
        throw new RuntimeException('Financial invariant: '.$label);
    }
};
$key = static fn (array $data) => ['idempotency_key' => (string) Str::uuid(), ...$data];
try {
    $result = app(TenantContext::class)->run($u->tenant_id, fn () => app(OfflineRuntimeLicense::class)->withLaboratoryFinancialScope($u, function () use ($u, $key, $check) {
        $initial = app(OfflineRuntimeLicense::class)->status($u);
        $check($initial['status'] === 'active', 'valid real runtime license');
        $remaining = $initial['claims']['expires_at'] - time();
        $check($remaining > 0 && $remaining <= 600, 'remaining contractual validity before initial obligation');
        file_put_contents($GLOBALS['root'].'/financial-validity.private.json', json_encode(['remaining_contract_seconds' => $remaining, 'process_limit_seconds' => 720, 'authority_limit_seconds' => 900]));
        $check(OfflineOperationalContext::financialAuthority(), 'ephemeral CLI authority');
        $category = Category::create(['name' => 'SIMULADO integración', 'color' => '#1769CB']);
        $product = Product::create(['name' => 'SIMULADO comida B4', 'sku' => 'B4-SIMULADO', 'category_id' => $category->id, 'sale_price' => '100.00', 'is_active' => true, 'is_available' => true])->refresh();
        $transfer = PaymentMethod::create(['code' => 'lab-transfer', 'name' => 'SIMULADO transferencia manual', 'kind' => 'non_cash', 'is_active' => true, 'revision' => 1]);
        SalesSetting::firstOrFail()->update(['configured' => true, 'tax_mode' => 'none', 'tax_rate' => '0', 'tip_enabled' => true, 'tip_tax_mode' => 'excluded']);
        $station = new KitchenStation(['name' => 'SIMULADO cocina B4', 'color' => '#1769CB', 'target_minutes' => 10, 'is_active' => true]);
        $station->branch_id = config('local_server.branch');
        $station->save();
        KitchenRoute::create(['branch_id' => $station->branch_id, 'product_id' => $product->id, 'kitchen_station_id' => $station->id, 'is_active' => true, 'revision' => 1]);
        $orderData = static fn () => $key(['branch_id' => $station->branch_id, 'currency' => 'COP', 'channel' => 'takeaway', 'items' => [['product_id' => $product->id, 'quantity' => 1, 'expected_unit_price' => '100.00', 'product_revision' => $product->revision]]]);
        $order = app(CreateOrder::class)->execute($u, $orderData());
        app(KitchenWorkflow::class)->dispatch($u, $order, $key(['order_revision' => $order->revision]));
        $order->refresh();
        $ticket = KitchenTicket::where('order_id', $order->id)->firstOrFail();
        $cash = app(CashOperations::class)->open($u, CashRegister::firstOrFail(), $key(['opening_amount' => '1000', 'currency' => 'COP']));
        $payment = $key(['cash_session_id' => $cash->id, 'cash_revision' => $cash->revision, 'order_revision' => $order->revision, 'settings_revision' => 1, 'discount_amount' => '0', 'tip_amount' => '10', 'tip_confirmed' => true, 'tip_allocation_enabled' => true, 'tip_allocation_amount' => '4', 'payment_amount' => '40', 'expected_total' => '110', 'received_amount' => '40']);
        $sale = app(CollectCash::class)->execute($u, $order, $payment);
        $check($sale->status === 'partially_paid', 'initial partial payment');
        $check(app(CollectCash::class)->execute($u, $order, $payment)->id === $sale->id, 'partial replay');
        $deadline = $initial['claims']['expires_at'];
        file_put_contents($GLOBALS['root'].'/financial-stage.private.json', json_encode(['phase' => 'waiting_natural_expiry', 'expires_at' => $deadline, 'sale' => $sale->id]));
        while (time() < $deadline) {
            B4Supervision::assertStorage();
            usleep(250000);
        }
        $check(app(OfflineRuntimeLicense::class)->status($u)['status'] === 'expired', 'natural expiry without clock manipulation');
        try {
            app(CreateOrder::class)->execute($u, $orderData());
            throw new RuntimeException('New debt accepted after expiry');
        } catch (HttpExceptionInterface $e) {
            $check($e->getStatusCode() === 409, 'expiry rejects new orders');
        }
        $cash->refresh();
        $cashMethod = PaymentMethod::where('kind', 'cash')->firstOrFail();
        $mixed = $key(['sale_revision' => $sale->revision, 'expected_balance' => '70', 'cash_session_id' => $cash->id, 'cash_revision' => $cash->revision, 'payments' => [
            ['payment_method_id' => $cashMethod->id, 'method_revision' => $cashMethod->revision, 'amount' => '30', 'received_amount' => '30', 'tip_allocation_amount' => '3'],
            ['payment_method_id' => $transfer->id, 'method_revision' => $transfer->revision, 'amount' => '40', 'received_amount' => '40', 'reference' => 'SIMULADO manual sin confirmación bancaria', 'tip_allocation_amount' => '3'],
        ]]);
        $sale = app(AddPayments::class)->execute($u, $sale, $mixed);
        $check(app(AddPayments::class)->execute($u, $sale, $mixed)->id === $sale->id && $sale->payments()->count() === 3, 'mixed replay and no duplicates');
        $cash->refresh();
        $paid = $sale->payments()->where('method_kind', 'cash')->firstOrFail();
        $refund = $key(['sale_revision' => $sale->revision, 'expected_refundable' => '110', 'cash_session_id' => $cash->id, 'cash_revision' => $cash->revision, 'reason' => 'SIMULADO devolución B4', 'refunds' => [['payment_id' => $paid->id, 'amount' => '5', 'tip_allocation_amount' => '1']]]);
        $sale = app(PartialRefund::class)->execute($u, $sale, $refund);
        $check(app(PartialRefund::class)->execute($u, $sale, $refund)->id === $sale->id && $sale->refunds()->count() === 1, 'refund replay');
        $check(bccomp($sale->total, '110', 4) === 0, 'original debt ceiling');
        $check(bccomp(app(SaleBalance::class)->amounts($sale)['net_paid_amount'], '105', 4) === 0, 'net payment');
        $check(bccomp($sale->refunds()->first()->tip_allocation_amount, '1', 4) === 0, 'explicit refunded tip');
        foreach (['preparing', 'ready', 'delivered'] as $state) {
            $ticket = app(KitchenWorkflow::class)->transition($u, $ticket, $key(['revision' => $ticket->revision, 'status' => $state]));
        }
        $cash->refresh();
        $check(bccomp($cash->expected_amount, '1065', 4) === 0, 'cash invariant');
        $closed = app(CashOperations::class)->close($u, $cash, $key(['revision' => $cash->revision, 'counted_amount' => '1065', 'closing_note' => 'SIMULADO cierre B4']));
        $check(bccomp($closed->difference, '0', 4) === 0, 'cash close');
        $check(DB::table('sales')->count() === 1 && DB::table('payments')->count() === 3, 'final row counts');
        // The ephemeral CLI scope must not fall back to its earlier in-memory
        // public keys when the live sealed runtime identity becomes unavailable.
        $identity = $GLOBALS['root'].'/commercial/identity.dpapi';
        $held = $identity.'.financial-evidence-held';
        $digest = hash_file('sha256', $identity);
        if (file_exists($held) || ! rename($identity, $held)) {
            throw new RuntimeException('Preserve identity evidence');
        }
        try {
            try {
                OfflineOperationAccess::security($u, true);
                throw new RuntimeException('CLI scope ignored missing runtime trust');
            } catch (HttpExceptionInterface $e) {
                $check($e->getStatusCode() === 423, 'live runtime trust required inside financial scope');
            }
        } finally {
            rename($held, $identity);
        }
        $check(hash_equals($digest, hash_file('sha256', $identity)), 'sealed identity restored unchanged');

        return ['passed' => true, 'sales' => 1, 'payments' => 3, 'gross' => '110.00', 'refunds' => '5.00', 'net_paid' => '105.00', 'tip_documented' => '10.00', 'tip_refunded' => '1.00', 'cash_close' => '1065.00', 'cash_difference' => '0.00', 'kitchen' => 'delivered', 'expires_at' => $deadline];
    }));
    $check(! OfflineOperationalContext::financialAuthority(), 'authority cleared');
    file_put_contents($root.'/financial-result.private.json', json_encode($result));
    echo json_encode($result);
} catch (Throwable $e) {
    Log::error('laboratory.financial.failed', ['exception' => get_class($e), 'message' => $e->getMessage()]);
    exit(1);
}
