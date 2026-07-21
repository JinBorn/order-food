<?php

declare(strict_types=1);

namespace App\MealOrder;

final class MealOrder
{
    public const STATUS_ACTIVE = 1;
    public const STATUS_CANCELLED_BY_USER = 2;
    public const STATUS_NEEDS_RECONFIRMATION = 3;
    public const STATUS_CANCELLED_BY_MENU = 4;
    public const STATUS_NEEDS_ADMIN_ATTENTION = 5;

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_ACTIVE => '已点餐',
        self::STATUS_CANCELLED_BY_USER => '用户已取消',
        self::STATUS_NEEDS_RECONFIRMATION => '菜单已更新，待重新确认',
        self::STATUS_CANCELLED_BY_MENU => '供餐已取消',
        self::STATUS_NEEDS_ADMIN_ATTENTION => '菜单已变更，待管理员处理',
    ];

    /** @var list<int> */
    public const EFFECTIVE_STATUSES = [self::STATUS_ACTIVE];

    public const MEAL_BREAKFAST = 1;
    public const MEAL_LUNCH = 2;
    public const MEAL_DINNER = 3;

    /** @var array<int, string> */
    public const MEAL_TYPES = [
        self::MEAL_BREAKFAST => '早餐',
        self::MEAL_LUNCH => '午餐',
        self::MEAL_DINNER => '晚餐',
    ];

    public static function statusName(int $status): string
    {
        return self::STATUSES[$status] ?? '未知状态';
    }

    public static function mealTypeName(int $mealType): string
    {
        return self::MEAL_TYPES[$mealType] ?? '未知餐次';
    }

    public static function isEffective(int $status): bool
    {
        return in_array($status, self::EFFECTIVE_STATUSES, true);
    }
}
