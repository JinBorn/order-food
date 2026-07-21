<?php

declare(strict_types=1);

namespace App\MealOrder;

use App\Shared\Exception\BusinessException;

final class OrderStatePolicy
{
    public function saveAction(int $status): int
    {
        return match ($status) {
            MealOrder::STATUS_ACTIVE => OrderRevision::ACTION_MODIFY,
            MealOrder::STATUS_CANCELLED_BY_USER => OrderRevision::ACTION_REORDER,
            MealOrder::STATUS_NEEDS_RECONFIRMATION => OrderRevision::ACTION_RECONFIRM,
            MealOrder::STATUS_CANCELLED_BY_MENU => throw new BusinessException('供餐已取消，不能重新点餐'),
            MealOrder::STATUS_NEEDS_ADMIN_ATTENTION => throw new BusinessException('菜单变更待管理员处理，不能重新点餐'),
            default => throw new BusinessException('当前订单状态不允许修改'),
        };
    }

    public function assertCancellable(int $status): void
    {
        if ($status === MealOrder::STATUS_CANCELLED_BY_USER) {
            throw new BusinessException('订单已经取消');
        }
        if (in_array($status, [MealOrder::STATUS_CANCELLED_BY_MENU, MealOrder::STATUS_NEEDS_ADMIN_ATTENTION], true)) {
            throw new BusinessException('当前订单状态不允许取消');
        }
        if (!in_array($status, [MealOrder::STATUS_ACTIVE, MealOrder::STATUS_NEEDS_RECONFIRMATION], true)) {
            throw new BusinessException('当前订单状态不允许取消');
        }
    }
}
