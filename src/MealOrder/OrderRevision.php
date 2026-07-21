<?php

declare(strict_types=1);

namespace App\MealOrder;

final class OrderRevision
{
    public const ACTION_SUBMIT = 1;
    public const ACTION_MODIFY = 2;
    public const ACTION_CANCEL_BY_USER = 3;
    public const ACTION_REORDER = 4;
    public const ACTION_RECONFIRM = 5;
    public const ACTION_MENU_INVALIDATED = 6;
    public const ACTION_CANCEL_BY_MENU = 7;
    public const ACTION_MENU_CHANGED_AFTER_DEADLINE = 8;

    /** @var array<int, string> */
    public const ACTIONS = [
        self::ACTION_SUBMIT => '首次提交',
        self::ACTION_MODIFY => '修改点餐',
        self::ACTION_CANCEL_BY_USER => '用户取消',
        self::ACTION_REORDER => '取消后重新点餐',
        self::ACTION_RECONFIRM => '菜单更新后重新确认',
        self::ACTION_MENU_INVALIDATED => '菜单版本失效',
        self::ACTION_CANCEL_BY_MENU => '供餐取消',
        self::ACTION_MENU_CHANGED_AFTER_DEADLINE => '截止后菜单变更',
    ];

    public static function actionName(int $action): string
    {
        return self::ACTIONS[$action] ?? '未知动作';
    }
}
