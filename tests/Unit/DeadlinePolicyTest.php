<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\MealMenu\DeadlinePolicy;
use PHPUnit\Framework\TestCase;

final class DeadlinePolicyTest extends TestCase
{
    public function testMondayDeadlineIsSundayAtFourPm(): void
    {
        $deadline = (new DeadlinePolicy())->defaultFor('2026-07-20');

        self::assertSame('2026-07-19 16:00:00', $deadline->format('Y-m-d H:i:s'));
        self::assertSame('Asia/Shanghai', $deadline->getTimezone()->getName());
    }

    public function testOverrideWinsOverDefault(): void
    {
        $deadline = (new DeadlinePolicy())->resolve('2026-07-20', '2026-07-18 18:30:00');

        self::assertSame('2026-07-18 18:30:00', $deadline->format('Y-m-d H:i:s'));
    }
}
