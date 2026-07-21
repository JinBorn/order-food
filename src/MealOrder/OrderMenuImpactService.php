<?php

declare(strict_types=1);

namespace App\MealOrder;

use App\Shared\Exception\BusinessException;

final readonly class OrderMenuImpactService
{
    public function __construct(private OrderRepository $orders) {}

    public function needsReconfirmation(int $publicationId, ?int $actorUserId, string $reason): void
    {
        $this->apply(
            $publicationId,
            MealOrder::STATUS_NEEDS_RECONFIRMATION,
            OrderRevision::ACTION_MENU_INVALIDATED,
            $actorUserId,
            $reason,
        );
    }

    public function cancelByMenu(int $publicationId, ?int $actorUserId, string $reason): void
    {
        $this->apply(
            $publicationId,
            MealOrder::STATUS_CANCELLED_BY_MENU,
            OrderRevision::ACTION_CANCEL_BY_MENU,
            $actorUserId,
            $reason,
        );
    }

    public function needsAdminAttention(int $publicationId, ?int $actorUserId, string $reason): void
    {
        $this->apply(
            $publicationId,
            MealOrder::STATUS_NEEDS_ADMIN_ATTENTION,
            OrderRevision::ACTION_MENU_CHANGED_AFTER_DEADLINE,
            $actorUserId,
            $reason,
        );
    }

    private function apply(int $publicationId, int $status, int $action, ?int $actorUserId, string $reason): void
    {
        foreach ($this->orders->activeByPublication($publicationId) as $order) {
            $orderId = (int) $order['id'];
            $currentRevision = (int) $order['revision_no'];
            $revisionNo = $currentRevision + 1;
            if (!$this->orders->updateOptimistic($orderId, $currentRevision, [
                'status' => $status,
                'revision_no' => $revisionNo,
                'updated_at' => date('Y-m-d H:i:s'),
            ])) {
                throw new BusinessException('菜单关联订单已被并发更新，请重试');
            }
            $snapshot = $this->orders->latestRevisionSnapshot($orderId) ?? [];
            $snapshot['reason'] = $reason;
            $snapshot['previous_status'] = (int) $order['status'];
            $this->orders->appendRevision(
                $orderId,
                $revisionNo,
                $action,
                $status,
                $publicationId,
                $snapshot,
                $actorUserId,
            );
        }
    }
}
