<?php

namespace Tests\Unit;

use App\Domains\Sales\PaymentReportGroups;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleRefund;
use App\Models\User;
use PHPUnit\Framework\TestCase;

final class PaymentReportGroupsCurrencyTest extends TestCase
{
    public function test_identical_method_labels_never_merge_currencies(): void
    {
        $payments = collect();
        foreach (['COP', 'USD'] as $index => $currency) {
            $payment = (new Payment)->forceFill(['sale_id' => $index + 1, 'payment_method_id' => 9, 'method' => 'bank', 'method_name' => 'Transferencia', 'method_kind' => 'non_cash', 'amount' => '100.01']);
            $payment->setRelation('sale', (new Sale)->forceFill(['currency' => $currency]))->setRelation('refunds', collect([(new SaleRefund)->forceFill(['amount' => '0.01'])]));
            $payments->push($payment);
        }
        $section = (new PaymentReportGroups)->section(new User, $payments, 'method');
        $this->assertCount(2, $section['rows']);
        $this->assertSame(['COP', 'USD'], array_column($section['rows'], 1));
        $this->assertSame(['100.0000', '100.0000'], array_column($section['rows'], 6));
    }
}
