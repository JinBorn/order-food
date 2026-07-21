<?php

declare(strict_types=1);

namespace App\MealOrder;

use App\Shared\Exception\BusinessException;
use App\Shared\Exception\ForbiddenException;
use App\Shared\Exception\NotFoundException;
use App\Shared\Exception\ValidationException;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Exception\IntegrityException;

final readonly class OrderService
{
    private const TIMEZONE = 'Asia/Shanghai';

    public function __construct(
        private ConnectionInterface $db,
        private OrderRepository $orders,
        private PublishedMenuReader $publications,
        private OrderSelectionValidator $selections,
        private OrderStatePolicy $states,
    ) {}

    /**
     * @param list<int> $selectedItemIds
     * @return array<string, mixed>
     */
    public function save(
        int $userId,
        string $date,
        int $mealType,
        int $publicationId,
        array $selectedItemIds,
        int $expectedRevision,
        ?int $targetUserId = null,
    ): array {
        $date = $this->date($date);
        $this->assertMealType($mealType);
        $actualUserId = $targetUserId ?? $userId;
        if ($publicationId < 1) {
            throw new ValidationException('请选择供应商和菜单');
        }
        if ($expectedRevision < 0) {
            throw new ValidationException('订单修订号不合法');
        }

        $publication = $this->publications->current($publicationId);
        if ((string) ($publication['date'] ?? '') !== $date || (int) ($publication['meal_type'] ?? 0) !== $mealType) {
            throw new ValidationException('菜单不属于当前日期餐次');
        }
        $this->assertBeforeDeadline($publication);
        $selectedItems = $this->selections->validate($publication, $selectedItemIds);
        $supplier = $publication['supplier'] ?? null;
        if (!is_array($supplier) || (int) ($supplier['id'] ?? 0) < 1) {
            throw new ValidationException('菜单供应商快照不完整');
        }

        try {
            /** @var array<string, mixed> $result */
            $result = $this->db->transaction(function () use (
                $userId,
                $actualUserId,
                $date,
                $mealType,
                $publicationId,
                $publication,
                $selectedItems,
                $supplier,
                $expectedRevision,
            ): array {
                $current = $this->orders->findForUserMeal($actualUserId, $date, $mealType, true);
                $now = date('Y-m-d H:i:s');
                if ($current === null) {
                    if ($expectedRevision !== 0) {
                        throw new BusinessException('订单已被更新，请刷新后重试');
                    }
                    $revisionNo = 1;
                    $action = OrderRevision::ACTION_SUBMIT;
                    $orderId = $this->orders->insert([
                        'user_id' => $actualUserId,
                        'meal_date' => $date,
                        'meal_type' => $mealType,
                        'publication_id' => $publicationId,
                        'supplier_id' => (int) $supplier['id'],
                        'status' => MealOrder::STATUS_ACTIVE,
                        'revision_no' => $revisionNo,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    $currentRevision = (int) $current['revision_no'];
                    if ($currentRevision !== $expectedRevision) {
                        throw new BusinessException('订单已被更新，请刷新后重试');
                    }
                    $action = $this->states->saveAction((int) $current['status']);
                    $revisionNo = $currentRevision + 1;
                    $orderId = (int) $current['id'];
                    if (!$this->orders->updateOptimistic($orderId, $currentRevision, [
                        'publication_id' => $publicationId,
                        'supplier_id' => (int) $supplier['id'],
                        'status' => MealOrder::STATUS_ACTIVE,
                        'revision_no' => $revisionNo,
                        'updated_at' => $now,
                    ])) {
                        throw new BusinessException('订单已被更新，请刷新后重试');
                    }
                }

                $this->orders->replaceItems($orderId, $selectedItems);
                $this->orders->appendRevision(
                    $orderId,
                    $revisionNo,
                    $action,
                    MealOrder::STATUS_ACTIVE,
                    $publicationId,
                    $this->revisionSnapshot($date, $mealType, $publication, $selectedItems),
                    $userId,
                );

                return $this->formatOrder($this->orders->findById($orderId) ?? [], $selectedItems);
            });

            return $result;
        } catch (IntegrityException $exception) {
            throw new BusinessException('订单已存在或已被更新，请刷新后重试', previous: $exception);
        }
    }

    /** @return array<string, mixed> */
    public function cancel(int $userId, int $orderId, int $expectedRevision): array
    {
        if ($orderId < 1 || $expectedRevision < 1) {
            throw new ValidationException('订单参数不合法');
        }

        /** @var array<string, mixed> $result */
        $result = $this->db->transaction(function () use ($userId, $orderId, $expectedRevision): array {
            $order = $this->orders->findById($orderId, true);
            if ($order === null) {
                throw new NotFoundException('订单不存在');
            }
            if ((int) $order['user_id'] !== $userId) {
                throw new ForbiddenException('只能取消自己的订单');
            }
            if ((int) $order['revision_no'] !== $expectedRevision) {
                throw new BusinessException('订单已被更新，请刷新后重试');
            }
            $this->states->assertCancellable((int) $order['status']);

            $publicationId = (int) ($order['publication_id'] ?? 0);
            $publication = $this->publications->any($publicationId);
            $this->assertBeforeDeadline($publication);
            $revisionNo = $expectedRevision + 1;
            if (!$this->orders->updateOptimistic($orderId, $expectedRevision, [
                'status' => MealOrder::STATUS_CANCELLED_BY_USER,
                'revision_no' => $revisionNo,
                'updated_at' => date('Y-m-d H:i:s'),
            ])) {
                throw new BusinessException('订单已被更新，请刷新后重试');
            }
            $items = $this->orders->items($orderId);
            $this->orders->appendRevision(
                $orderId,
                $revisionNo,
                OrderRevision::ACTION_CANCEL_BY_USER,
                MealOrder::STATUS_CANCELLED_BY_USER,
                $publicationId,
                $this->revisionSnapshot((string) $order['meal_date'], (int) $order['meal_type'], $publication, $items, '用户取消'),
                $userId,
            );

            return $this->formatOrder($this->orders->findById($orderId) ?? [], $items);
        });

        return $result;
    }

    /** @return array{weeks:list<array<string,mixed>>,range:array{from:string,to:string}} */
    public function overview(int $userId): array
    {
        $today = new DateTimeImmutable('today', new DateTimeZone(self::TIMEZONE));
        $fromDate = $today->modify('monday this week');
        $toDate = $fromDate->modify('+20 days');
        $from = $fromDate->format('Y-m-d');
        $to = $toDate->format('Y-m-d');
        $slots = [];
        foreach ($this->publications->range($from, $to) as $publication) {
            $key = (string) $publication['date'] . ':' . (int) $publication['meal_type'];
            $publication['is_open'] = $this->isBeforeDeadline($publication);
            $slots[$key] ??= [
                'date' => (string) $publication['date'],
                'meal_type' => (int) $publication['meal_type'],
                'meal_type_name' => MealOrder::mealTypeName((int) $publication['meal_type']),
                'publications' => [],
                'order' => null,
            ];
            $slots[$key]['publications'][] = $publication;
        }
        foreach ($this->orders->forUserRange($userId, $from, $to) as $order) {
            $key = (string) $order['meal_date'] . ':' . (int) $order['meal_type'];
            $slots[$key] ??= [
                'date' => (string) $order['meal_date'],
                'meal_type' => (int) $order['meal_type'],
                'meal_type_name' => MealOrder::mealTypeName((int) $order['meal_type']),
                'publications' => [],
                'order' => null,
            ];
            $snapshotValue = $order['revision_snapshot'] ?? null;
            /** @var array<string, mixed> $snapshot */
            $snapshot = is_array($snapshotValue) && !array_is_list($snapshotValue) ? $snapshotValue : [];
            $menuValue = $snapshot['menu'] ?? null;
            /** @var array<string, mixed> $menu */
            $menu = is_array($menuValue) && !array_is_list($menuValue) ? $menuValue : [];
            $itemsValue = $order['items'] ?? null;
            /** @var list<array<string, mixed>> $orderItems */
            $orderItems = is_array($itemsValue) && array_is_list($itemsValue) ? $itemsValue : [];
            $slots[$key]['order'] = $this->formatOrder($order, $orderItems) + [
                'menu_snapshot' => $menu,
                'can_cancel' => $this->canCancelOrder((int) $order['status'], $menu),
            ];
        }

        $weeks = [];
        for ($weekIndex = 0; $weekIndex < 3; $weekIndex++) {
            $weekStart = $fromDate->modify('+' . ($weekIndex * 7) . ' days');
            $weekEnd = $weekStart->modify('+6 days');
            $days = [];
            foreach ($slots as $slot) {
                $date = $slot['date'];
                if ($date < $weekStart->format('Y-m-d') || $date > $weekEnd->format('Y-m-d')) {
                    continue;
                }
                $days[$date] ??= ['date' => $date, 'meals' => []];
                $days[$date]['meals'][] = $slot;
            }
            ksort($days);
            $weeks[] = [
                'index' => $weekIndex,
                'start' => $weekStart->format('Y-m-d'),
                'end' => $weekEnd->format('Y-m-d'),
                'days' => array_values($days),
            ];
        }

        return ['weeks' => $weeks, 'range' => ['from' => $from, 'to' => $to]];
    }

    /** @return array{items:list<array<string,mixed>>,total:int,page:int,page_size:int,supplier_options:list<array{id:int,name:string}>} */
    public function list(OrderFilter $filter): array
    {
        return $this->orders->list($filter);
    }

    /** @return list<array<string, mixed>> */
    public function revisions(int $orderId): array
    {
        if ($this->orders->findById($orderId) === null) {
            throw new NotFoundException('订单不存在');
        }

        return $this->orders->revisions($orderId);
    }

    /** @param array<string, mixed> $publication */
    private function assertBeforeDeadline(array $publication): void
    {
        if (!$this->isBeforeDeadline($publication)) {
            throw new BusinessException('已超过点餐截止时间，订单已锁定');
        }
    }

    /** @param array<string, mixed> $publication */
    private function isBeforeDeadline(array $publication): bool
    {
        try {
            $deadline = new DateTimeImmutable((string) ($publication['deadline_at'] ?? ''), new DateTimeZone(self::TIMEZONE));
        } catch (Throwable) {
            throw new ValidationException('菜单截止时间快照不合法');
        }

        return new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE)) < $deadline;
    }

    /** @param array<string, mixed> $menu */
    private function canCancelOrder(int $status, array $menu): bool
    {
        return in_array($status, [MealOrder::STATUS_ACTIVE, MealOrder::STATUS_NEEDS_RECONFIRMATION], true)
            && $menu !== []
            && $this->isBeforeDeadline($menu);
    }

    /**
     * @param array<string, mixed> $publication
     * @param list<array<string, mixed>> $selectedItems
     * @return array<string, mixed>
     */
    private function revisionSnapshot(string $date, int $mealType, array $publication, array $selectedItems, string $reason = ''): array
    {
        return [
            'date' => $date,
            'meal_type' => $mealType,
            'meal_type_name' => MealOrder::mealTypeName($mealType),
            'menu' => $publication,
            'selected_items' => $selectedItems,
            'reason' => $reason,
        ];
    }

    /**
     * @param array<string, mixed> $order
     * @param list<array<string, mixed>> $items
     * @return array<string, mixed>
     */
    private function formatOrder(array $order, array $items): array
    {
        $status = (int) ($order['status'] ?? 0);

        return [
            'id' => (int) ($order['id'] ?? 0),
            'user_id' => (int) ($order['user_id'] ?? 0),
            'meal_date' => (string) ($order['meal_date'] ?? ''),
            'meal_type' => (int) ($order['meal_type'] ?? 0),
            'meal_type_name' => MealOrder::mealTypeName((int) ($order['meal_type'] ?? 0)),
            'publication_id' => $order['publication_id'] === null ? null : (int) $order['publication_id'],
            'supplier_id' => $order['supplier_id'] === null ? null : (int) $order['supplier_id'],
            'status' => $status,
            'status_name' => MealOrder::statusName($status),
            'revision_no' => (int) ($order['revision_no'] ?? 0),
            'items' => $items,
            'updated_at' => (string) ($order['updated_at'] ?? ''),
        ];
    }

    private function date(string $value): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone(self::TIMEZONE));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new ValidationException('日期格式必须为 YYYY-MM-DD');
        }

        return $value;
    }

    private function assertMealType(int $mealType): void
    {
        if (!isset(MealOrder::MEAL_TYPES[$mealType])) {
            throw new ValidationException('餐次不合法');
        }
    }
}
