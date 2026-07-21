<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\MealOrder\MealOrder;
use App\MealOrder\OrderFilter;
use App\Shared\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

final class MealOrderTest extends TestCase
{
    public function testOnlyActiveOrdersAreEffective(): void
    {
        self::assertTrue(MealOrder::isEffective(MealOrder::STATUS_ACTIVE));
        self::assertFalse(MealOrder::isEffective(MealOrder::STATUS_CANCELLED_BY_USER));
        self::assertFalse(MealOrder::isEffective(MealOrder::STATUS_NEEDS_RECONFIRMATION));
        self::assertSame('午餐', MealOrder::mealTypeName(MealOrder::MEAL_LUNCH));
    }

    public function testOrderFilterKeepsZeroLikeNullableValuesAndCapsPageSize(): void
    {
        $filter = OrderFilter::create(0, 500, ' 张三 ', 0, null, null, 2, 3, 1);

        self::assertSame(1, $filter->page);
        self::assertSame(100, $filter->pageSize);
        self::assertSame('张三', $filter->keyword);
        self::assertSame(0, $filter->branch);
        self::assertSame(2, $filter->mealType);
    }

    public function testOrderFilterRejectsReversedDateRange(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('结束日期不能早于开始日期');

        OrderFilter::create(1, 50, '', null, '2026-07-20', '2026-07-19', null, null, null);
    }
}
