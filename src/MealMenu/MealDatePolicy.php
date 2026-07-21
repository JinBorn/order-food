<?php

declare(strict_types=1);

namespace App\MealMenu;

use App\Shared\Exception\BusinessException;
use DateTimeImmutable;
use DateTimeZone;

final readonly class MealDatePolicy
{
    private const TIMEZONE = 'Asia/Shanghai';

    public function isPast(DateTimeImmutable $mealDate): bool
    {
        $timezone = new DateTimeZone(self::TIMEZONE);
        $date = $mealDate->setTimezone($timezone)->setTime(0, 0);
        $today = new DateTimeImmutable('today', $timezone);

        return $date < $today;
    }

    public function assertEditable(DateTimeImmutable $mealDate): void
    {
        if ($this->isPast($mealDate)) {
            throw new BusinessException('过去日期不能录入或修改菜单');
        }
    }
}
