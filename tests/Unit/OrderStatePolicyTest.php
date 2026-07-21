<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\MealOrder\MealOrder;
use App\MealOrder\OrderRevision;
use App\MealOrder\OrderStatePolicy;
use App\Shared\Exception\BusinessException;
use PHPUnit\Framework\TestCase;

final class OrderStatePolicyTest extends TestCase
{
    public function testSaveActionsCoverModifyReorderAndReconfirmation(): void
    {
        $policy = new OrderStatePolicy();

        self::assertSame(OrderRevision::ACTION_MODIFY, $policy->saveAction(MealOrder::STATUS_ACTIVE));
        self::assertSame(OrderRevision::ACTION_REORDER, $policy->saveAction(MealOrder::STATUS_CANCELLED_BY_USER));
        self::assertSame(OrderRevision::ACTION_RECONFIRM, $policy->saveAction(MealOrder::STATUS_NEEDS_RECONFIRMATION));
    }

    public function testMenuCancellationCannotBeReordered(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('供餐已取消');

        (new OrderStatePolicy())->saveAction(MealOrder::STATUS_CANCELLED_BY_MENU);
    }

    public function testActiveAndNeedsReconfirmationCanBeCancelled(): void
    {
        $policy = new OrderStatePolicy();
        $policy->assertCancellable(MealOrder::STATUS_ACTIVE);
        $policy->assertCancellable(MealOrder::STATUS_NEEDS_RECONFIRMATION);

        self::assertTrue(true);
    }

    public function testAlreadyCancelledOrderCannotBeCancelledAgain(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('订单已经取消');

        (new OrderStatePolicy())->assertCancellable(MealOrder::STATUS_CANCELLED_BY_USER);
    }
}
