<?php

namespace Tests\Feature;

use App\Domains\Cash\CashOperations;
use App\Domains\Orders\CreateOrder;
use App\Domains\Sales\CollectCash;
use App\Models\CashRegister;
use App\Models\IdempotencyRecord;
use App\Models\Payment;
use App\Models\Sale;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;
use Tests\Support\OfflineOperationalFixture;

final class OfflineOperationalConcurrencyTest extends SqlConcurrencyTestCase
{
    use OfflineOperationalFixture;

    public function test_concurrent_expired_payments_preserve_balance_and_idempotency(): void
    {
        $this->requireSql();
        $f = $this->fixture(4);
        [$sale,$cash] = $this->scope($f, function () use ($f) {
            $order = app(CreateOrder::class)->execute($f['u'], $this->orderData($f));
            $cash = app(CashOperations::class)->open($f['u'], CashRegister::firstOrFail(), $this->key(['opening_amount' => '1000', 'currency' => 'COP']));
            $sale = app(CollectCash::class)->execute($f['u'], $order, $this->key(['cash_session_id' => $cash->id, 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 1, 'discount_amount' => '0', 'expected_total' => '100', 'received_amount' => '40', 'payment_amount' => '40']));

            return [$sale, $cash->fresh()];
        });
        while (time() < $f['claims']['expires_at']) {
            usleep(100000);
        }
        $command = $this->key(['sale_revision' => $sale->revision, 'expected_balance' => '60', 'cash_session_id' => $cash->id, 'cash_revision' => $cash->revision, 'payments' => [['payment_method_id' => 1, 'method_revision' => 1, 'amount' => '50', 'received_amount' => '50']]]);
        $input = ['operation' => 'offline.sale.payments', 'actor_id' => $f['u']->id, 'resource_id' => $sale->id, 'data' => $command, 'settings' => $f['settings'], 'public_key' => base64_encode($f['public'])];
        $r = $this->race([$input, $input]);
        $this->assertSame([200, 200], array_column($r, 'status'));
        $this->assertSame(1, IdempotencyRecord::withoutGlobalScopes()->where('key', $command['idempotency_key'])->count());
        $this->scope($f, function () use ($sale, $cash) {
            $this->assertSame('90.0000', $sale->fresh()->payments()->sum('amount'));
            $this->assertSame('1090.0000', $cash->fresh()->expected_amount);
        });
        $this->scope($f, function () use (&$sale, &$cash) {
            $sale = $sale->fresh();
            $cash = $cash->fresh();
        });
        $new = [...$command, 'sale_revision' => $sale->revision, 'expected_balance' => '10', 'cash_revision' => $cash->revision, 'payments' => [['payment_method_id' => 1, 'method_revision' => 1, 'amount' => '10', 'received_amount' => '10']]];
        $a = [...$input, 'data' => [...$new, 'idempotency_key' => (string) Str::uuid()]];
        $b = [...$input, 'data' => [...$new, 'idempotency_key' => (string) Str::uuid()]];
        $r = $this->race([$a, $b]);
        $statuses = array_column($r, 'status');
        sort($statuses);
        $this->assertSame([200, 409], $statuses);
        $this->scope($f, function () use ($sale, $cash) {
            $this->assertSame('100.0000', $sale->fresh()->payments()->sum('amount'));
            $this->assertSame('1100.0000', $cash->fresh()->expected_amount);
            $this->assertSame(1, Sale::count());
            $this->assertSame(3, Payment::count());
        });
    }
}
