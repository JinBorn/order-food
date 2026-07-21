<?php

declare(strict_types=1);

namespace App\MealMenu;

use DateTimeImmutable;
use DateTimeZone;

final class DeadlinePolicy
{
    private const TIMEZONE = 'Asia/Shanghai';

    public function defaultFor(string $mealDate): DateTimeImmutable
    {
        return (new DateTimeImmutable($mealDate, new DateTimeZone(self::TIMEZONE)))
            ->modify('-1 day')
            ->setTime(16, 0, 0);
    }

    public function resolve(string $mealDate, ?string $override): DateTimeImmutable
    {
        if ($override !== null && $override !== '') {
            return new DateTimeImmutable($override, new DateTimeZone(self::TIMEZONE));
        }

        return $this->defaultFor($mealDate);
    }

    public function isPast(DateTimeImmutable $deadline): bool
    {
        return new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE)) >= $deadline;
    }
}
