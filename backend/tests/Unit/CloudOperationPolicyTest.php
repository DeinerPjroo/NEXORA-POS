<?php

namespace Tests\Unit;

use App\Domains\Cloud\CloudModuleDependencies;
use App\Domains\Cloud\CloudOperationAccess;
use App\Domains\Cloud\CommercialServiceContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CloudOperationPolicyTest extends TestCase
{
    #[DataProvider('starts')]
    public function test_new_administrative_commitments_require_their_commercial_module(string $action, array $data, string $module): void
    {
        self::assertSame([$module], CloudOperationAccess::modulesFor($action, $data));
    }

    public static function starts(): array
    {
        return [
            ['inventory.item.create', [], 'inventory'], ['purchase.order.create', [], 'purchasing'],
            ['supplier.save.new', [], 'purchasing'], ['recipe.save.new', [], 'recipes'],
            ['customer.save.new', [], 'customers'], ['membership.program.new', [], 'memberships'],
            ['coupon.save.new', [], 'coupons'], ['employee.shift.create', [], 'attendance'],
            ['kitchen.station.create', [], 'kitchen'], ['employee.save.new', [], 'employees'],
            ['terminal.save.new', [], 'pos'], ['customer.membership.7', ['action' => 'enroll'], 'memberships'],
            ['employee.commission.policy', ['is_enabled' => true], 'commissions'],
            ['customer.loyalty.policy', ['is_enabled' => true], 'loyalty'],
            ['customer.loyalty.policy', ['is_enabled' => false, 'redemption_enabled' => true], 'loyalty'],
            ['inventory.cost.7', [], 'costs'],
            ['coupon.save.7', ['is_active' => true], 'coupons'], ['membership.program.7', ['is_active' => true], 'memberships'],
            ['recipe.save.7', ['is_active' => true], 'recipes'],
        ];
    }

    public function test_financial_completion_and_security_are_not_new_commercial_commitments(): void
    {
        foreach (['sale.collect.1', 'sale.payments.1', 'sale.refunds.1', 'cash.close.1', 'cash.movement.1', 'purchase.order.receive.1', 'purchase.order.cancel.1', 'supplier.payment.1', 'supplier.credit.1', 'supplier.recover.1', 'employee.attendance.leave.1', 'employee.shift.cancel.1', 'employee.security.1', 'terminal.binding.1', 'order.state.1', 'kitchen.dispatch.1', 'kitchen.ticket.state.1', 'inventory.consumption.resolve.1'] as $action) {
            self::assertSame([], CloudOperationAccess::modulesFor($action, []), $action);
        }
        self::assertSame([], CloudOperationAccess::modulesFor('customer.membership.7', ['action' => 'cancel']));
        foreach (['coupon.save.7', 'membership.program.7', 'recipe.save.7'] as $action) {
            self::assertSame([], CloudOperationAccess::modulesFor($action, ['is_active' => false]));
        }
        self::assertSame([], CloudOperationAccess::modulesFor('employee.commission.policy', ['is_enabled' => false]));
        self::assertSame([], CloudOperationAccess::modulesFor('customer.loyalty.policy', ['is_enabled' => false, 'redemption_enabled' => false]));
    }

    public function test_service_context_preserves_historical_and_explicit_grants_but_not_unknown_schema(): void
    {
        self::assertTrue(CommercialServiceContext::permits(null, 'kitchen'));
        self::assertTrue(CommercialServiceContext::permits(['schema_version' => 1, 'allowed_modules' => ['pos', 'kitchen']], 'kitchen'));
        self::assertFalse(CommercialServiceContext::permits(['schema_version' => 1, 'allowed_modules' => ['pos']], 'kitchen'));
        self::assertFalse(CommercialServiceContext::permits(['schema_version' => 99, 'allowed_modules' => ['kitchen']], 'kitchen'));
        $this->expectException(\LogicException::class);
        CommercialServiceContext::permits(null, 'unknown_module');
    }

    public function test_pos_cash_dependency_is_effective_without_mutating_frozen_input(): void
    {
        $terms = ['modules' => [['code' => 'pos', 'label' => 'POS anterior', 'available_in_application' => true]], 'limits' => ['terminal' => ['configured' => false]]];
        $effective = CloudModuleDependencies::effective($terms);
        self::assertCount(1, $terms['modules']);
        self::assertSame('cash', $effective['modules'][1]['code']);
        self::assertSame('pos', $effective['modules'][1]['included_by']);
        self::assertSame($terms['limits'], $effective['limits']);
        self::assertTrue(CommercialServiceContext::permits(['schema_version' => 1, 'allowed_modules' => ['pos']], 'cash'));
    }
}
