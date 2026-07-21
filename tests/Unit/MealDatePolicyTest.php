<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\MealMenu\MealDatePolicy;
use App\Shared\Exception\BusinessException;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class MealDatePolicyTest extends TestCase
{
    public function testPastDateIsRejected(): void
    {
        $policy = new MealDatePolicy();

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('过去日期不能录入或修改菜单');
        $policy->assertEditable(new DateTimeImmutable('yesterday', $this->timezone()));
    }

    public function testTodayIsEditable(): void
    {
        $policy = new MealDatePolicy();

        self::assertFalse($policy->isPast(new DateTimeImmutable('today', $this->timezone())));
        $policy->assertEditable(new DateTimeImmutable('today', $this->timezone()));
    }

    public function testFutureDateIsEditable(): void
    {
        $policy = new MealDatePolicy();

        self::assertFalse($policy->isPast(new DateTimeImmutable('tomorrow', $this->timezone())));
        $policy->assertEditable(new DateTimeImmutable('tomorrow', $this->timezone()));
    }

    private function timezone(): DateTimeZone
    {
        return new DateTimeZone('Asia/Shanghai');
    }
}
