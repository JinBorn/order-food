<?php

declare(strict_types=1);

namespace App\MealMenu;

use App\MealOrder\OrderMenuImpactService;
use App\Shared\Exception\BusinessException;
use App\Shared\Exception\NotFoundException;
use App\Shared\Exception\ValidationException;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Exception\IntegrityException;

use function array_map;
use function json_decode;
use function mb_strlen;
use function preg_match;
use function trim;

final readonly class MenuService
{
    public function __construct(
        private MenuRepository $menus,
        private SupplierRepository $suppliers,
        private DeadlinePolicy $deadlines,
        private MealDatePolicy $mealDates,
        private ConnectionInterface $db,
        private OrderMenuImpactService $orderImpacts,
    ) {}

    /** @return array{start:string,end:string,days:list<array<string,mixed>>} */
    public function week(string $start): array
    {
        $startDate = $this->date($start);
        $endDate = $startDate->modify('+6 days');
        $rows = $this->menus->week($startDate->format('Y-m-d'), $endDate->format('Y-m-d'));
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $startDate->modify("+{$i} days")->format('Y-m-d');
            $days[$date] = ['date' => $date, 'meals' => []];
        }
        foreach ($rows as $row) {
            $date = (string) $row['meal_date'];
            $mealType = (int) $row['meal_type'];
            $days[$date]['meals'][$mealType]['meal_type'] = $mealType;
            $days[$date]['meals'][$mealType]['slot'] = [
                'id' => (int) $row['slot_id'],
                'service_status' => (int) $row['service_status'],
            ];
            if ($row['menu_id'] !== null) {
                $days[$date]['meals'][$mealType]['menus'][] = $this->formatMenuRow($row);
            } else {
                $days[$date]['meals'][$mealType]['menus'] ??= [];
            }
        }
        foreach ($days as &$day) {
            $orderedMeals = [];
            for ($meal = 1; $meal <= 3; $meal++) {
                $mealData = $day['meals'][$meal] ?? ['meal_type' => $meal, 'slot' => null, 'menus' => []];
                $mealData['status'] = $this->mealStatus($mealData);
                $orderedMeals[] = $mealData;
            }
            $day['meals'] = $orderedMeals;
        }
        unset($day);

        return ['start' => $startDate->format('Y-m-d'), 'end' => $endDate->format('Y-m-d'), 'days' => array_values($days)];
    }

    /** @param array<string,mixed> $input */
    public function saveDraft(array $input, int $userId): array
    {
        $mealDate = $this->date((string) ($input['date'] ?? ''));
        $this->mealDates->assertEditable($mealDate);
        $date = $mealDate->format('Y-m-d');
        $mealType = (int) ($input['meal_type'] ?? 0);
        if (!in_array($mealType, [1, 2, 3], true)) {
            throw new ValidationException('餐次不合法');
        }
        $supplierId = (int) ($input['supplier_id'] ?? 0);
        $supplier = $this->suppliers->find($supplierId);
        if ($supplier === null || $supplier->status !== Supplier::STATUS_ENABLED) {
            throw new ValidationException('菜品类别与选餐规则不匹配');
        }
        $rule = MenuRule::create(
            (int) ($input['rule_type'] ?? MenuRule::SINGLE),
            $this->nullableInt($input['choose_count'] ?? null),
            $this->nullableInt($input['meat_count'] ?? null),
            $this->nullableInt($input['veg_count'] ?? null),
            (int) ($input['main_count'] ?? 1),
        );
        $items = $this->normalizeItems($input['items'] ?? [], $rule);
        $slotId = $this->menus->ensureSlot($date, $mealType, $userId);
        $menuId = $this->menus->upsertMenu($slotId, $supplierId, $rule, $this->nullableDateTime($input['deadline_override'] ?? null), $userId, $this->nullableInt($input['draft_revision'] ?? null));
        $this->menus->replaceItems($menuId, $items);

        return $this->menus->find($menuId) ?? [];
    }

    public function setNoService(string $date, int $mealType, int $userId): void
    {
        $slotId = $this->menus->ensureSlot($this->date($date)->format('Y-m-d'), $mealType, $userId);
        $slot = $this->menus->week($date, $date);
        foreach ($slot as $row) {
            if ((int) $row['meal_type'] === $mealType && $row['live_status'] !== null) {
                throw new BusinessException('操作不允许');
            }
        }
        $this->menus->setNoService($slotId, $userId);
    }

    public function setServing(string $date, int $mealType, int $userId): void
    {
        $slotId = $this->menus->ensureSlot($this->date($date)->format('Y-m-d'), $mealType, $userId);
        $this->menus->setServing($slotId);
    }


    public function delete(int $menuId): void
    {
        $menu = $this->menus->find($menuId);
        if ($menu === null) {
            throw new NotFoundException('菜单不存在');
        }
        if (($menu['live_status'] ?? null) !== null) {
            throw new BusinessException('菜单已发布，请先撤回后再删除');
        }
        // 曾发布过的菜单留有发布快照（可能被员工订单引用），物理删除会破坏追溯链，直接拒绝。
        if ($this->menus->latestPublication($menuId) !== null) {
            throw new BusinessException('该菜单存在发布记录，无法删除；如需调整请编辑后重新发布');
        }

        try {
            $this->menus->delete($menuId);
        } catch (IntegrityException $exception) {
            // 兜底：并发发布等场景下仍可能撞外键，转成业务提示而不是数据库错误。
            throw new BusinessException('该菜单存在关联数据，无法删除', previous: $exception);
        }
    }

    public function publish(int $menuId, int $userId, bool $emergency = false, string $reason = ''): array
    {
        if ($emergency && trim($reason) === '') {
            throw new ValidationException('请填写紧急操作原因');
        }
        /** @var array<string,mixed> $result */
        $result = $this->db->transaction(function () use ($menuId, $userId, $emergency, $reason): array {
            $row = $this->menus->find($menuId, true);
            if ($row === null) {
                throw new NotFoundException('菜单不存在');
            }
            if ((int) $row['service_status'] === 2) {
                throw new BusinessException('操作不允许');
            }
            $rule = MenuRule::fromRow($row);
            $items = $this->normalizeItems($row['items'], $rule);
            /** @var array<int,int> $counts */
            $counts = [];
            foreach ($items as $item) {
                if ($item['item_id'] < 1) {
                    throw new ValidationException('菜品类别与选餐规则不匹配');
                }
                $counts[$item['category']] = ($counts[$item['category']] ?? 0) + 1;
            }
            $rule->validateCounts($counts);
            $deadlineOverride = isset($row['deadline_override_at']) && is_string($row['deadline_override_at']) ? $row['deadline_override_at'] : null;
            $deadline = $this->deadlines->resolve((string) $row['meal_date'], $deadlineOverride);
            $deadlinePast = $this->deadlines->isPast($deadline);
            if ($deadlinePast && !$emergency) {
                throw new BusinessException('操作不允许');
            }
            $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Shanghai'));
            $snapshot = [
                'menu_id' => $menuId,
                'date' => (string) $row['meal_date'],
                'meal_type' => (int) $row['meal_type'],
                'supplier' => ['id' => (int) $row['supplier_id'], 'name' => (string) $row['supplier_name']],
                'rule' => [
                    'type' => $rule->type,
                    'name' => MenuRule::TYPES[$rule->type],
                    'description' => $rule->description(),
                    'choose_count' => $rule->chooseCount,
                    'meat_count' => $rule->meatCount,
                    'veg_count' => $rule->vegetableCount,
                    'main_count' => $rule->mainCount,
                ],
                'deadline_at' => $deadline->format(DATE_ATOM),
                'items' => array_map(static fn(array $item): array => [
                    'item_id' => $item['item_id'],
                    'name' => $item['name'],
                    'category' => $item['category'],
                    'category_name' => MenuRule::CATEGORIES[$item['category']],
                    'note' => $item['note'] ?? '',
                    'image_url' => $item['image_url'] ?? null,
                    'sort_order' => $item['sort_order'],
                ], $items),
            ];
            $oldPublicationId = (int) ($row['live_publication_id'] ?? 0);
            $oldWasLive = (int) ($row['live_status'] ?? 0) === 1 && $oldPublicationId > 0;
            $oldDeadlinePast = $this->snapshotDeadlinePast($row['live_snapshot'] ?? null, $deadline);
            $version = $this->menus->nextVersion($menuId);
            $publicationId = $this->menus->publish($menuId, $version, $snapshot, $emergency, trim($reason), $userId, $now);
            if ($oldWasLive) {
                $impactReason = trim($reason) !== '' ? trim($reason) : '';
                if ($oldDeadlinePast) {
                    $this->orderImpacts->needsAdminAttention($oldPublicationId, $userId, $impactReason);
                } else {
                    $this->orderImpacts->needsReconfirmation($oldPublicationId, $userId, $impactReason);
                }
            }

            return ['publication_id' => $publicationId, 'version_no' => $version, 'is_emergency' => $emergency, 'snapshot' => $snapshot];
        });

        return $result;
    }

    public function withdraw(int $menuId, int $userId, string $reason = ''): void
    {
        $this->db->transaction(function () use ($menuId, $userId, $reason): void {
            $row = $this->menus->find($menuId, true);
            if ($row === null) {
                throw new NotFoundException('菜单不存在');
            }
            if ($row['live_version_no'] === null || (int) ($row['live_status'] ?? 0) !== 1) {
                throw new BusinessException('操作不允许');
            }
            $deadlineOverride = isset($row['deadline_override_at']) && is_string($row['deadline_override_at']) ? $row['deadline_override_at'] : null;
            $deadline = $this->deadlines->resolve((string) $row['meal_date'], $deadlineOverride);
            if ($this->snapshotDeadlinePast($row['live_snapshot'] ?? null, $deadline)) {
                throw new BusinessException('已超过截止时间，无法操作');
            }
            $publicationId = (int) $row['live_publication_id'];
            $this->menus->endPublication($menuId, (int) $row['live_version_no'], 2, $userId, $reason);
            $this->menus->clearPublishedVersion($menuId, $userId);
            $this->orderImpacts->needsReconfirmation($publicationId, $userId, trim($reason) !== '' ? trim($reason) : '');
        });
    }

    public function emergencyCancel(int $menuId, int $userId, string $reason): void
    {
        if (trim($reason) === '') {
            throw new ValidationException('菜品类别与选餐规则不匹配');
        }
        $this->db->transaction(function () use ($menuId, $userId, $reason): void {
            $row = $this->menus->find($menuId, true);
            if ($row === null || $row['live_version_no'] === null || (int) ($row['live_status'] ?? 0) !== 1) {
                throw new NotFoundException('记录不存在');
            }
            $deadlineOverride = isset($row['deadline_override_at']) && is_string($row['deadline_override_at']) ? $row['deadline_override_at'] : null;
            $deadline = $this->deadlines->resolve((string) $row['meal_date'], $deadlineOverride);
            if (!$this->snapshotDeadlinePast($row['live_snapshot'] ?? null, $deadline)) {
                throw new BusinessException('操作不允许');
            }
            $publicationId = (int) $row['live_publication_id'];
            $this->menus->endPublication($menuId, (int) $row['live_version_no'], 4, $userId, trim($reason));
            $this->orderImpacts->cancelByMenu($publicationId, $userId, trim($reason));
        });
    }

    /** @return array<string,mixed> */
    public function publishDay(string $date, int $userId): array
    {
        $date = $this->date($date)->format('Y-m-d');
        /** @var list<array<string,mixed>> $success */
        $success = [];
        /** @var list<array<string,mixed>> $failed */
        $failed = [];
        foreach ($this->menus->week($date, $date) as $row) {
            if ($row['menu_id'] === null) {
                continue;
            }
            try {
                $success[] = $this->publish((int) $row['menu_id'], $userId);
            } catch (Throwable $exception) {
                $failed[] = [
                    'menu_id' => (int) $row['menu_id'],
                    'supplier_name' => (string) $row['supplier_name'],
                    'message' => $exception->getMessage(),
                ];
            }
        }

        return ['success' => $success, 'failed' => $failed];
    }

    /** @return array */
    public function copyMenu(int $sourceMenuId, string $targetDate, ?int $targetMealType, int $userId): array
    {
        $source = $this->menus->find($sourceMenuId);
        if ($source === null) {
            throw new NotFoundException('濠ф劘褰嶉崡鏇氱瑝鐎涙ê婀');
        }
        $targetMealDate = $this->date($targetDate);
        $this->mealDates->assertEditable($targetMealDate);
        $normalizedTargetDate = $targetMealDate->format('Y-m-d');
        $mealType = $targetMealType ?? (int) $source['meal_type'];
        $existing = $this->menus->findBySlotSupplier($normalizedTargetDate, $mealType, (int) $source['supplier_id']);
        if ($existing !== null && $existing['published_version_no'] !== null) {
            throw new BusinessException('操作不允许');
        }

        return $this->saveDraft([
            'date' => $normalizedTargetDate,
            'meal_type' => $mealType,
            'supplier_id' => (int) $source['supplier_id'],
            'rule_type' => (int) $source['rule_type'],
            'choose_count' => $source['choose_count'],
            'meat_count' => $source['meat_count'],
            'veg_count' => $source['veg_count'],
            'items' => $source['items'],
            'draft_revision' => $existing['draft_revision'] ?? null,
        ], $userId);
    }

    /** @return array{copied:int,skipped:list<string>} */
    public function copyWeek(string $sourceStart, string $targetStart, int $userId): array
    {
        $source = $this->date($sourceStart);
        $target = $this->date($targetStart);
        $rows = $this->menus->week($source->format('Y-m-d'), $source->modify('+6 days')->format('Y-m-d'));
        $copied = 0;
        $skipped = [];
        foreach ($rows as $row) {
            if ($row['menu_id'] === null) {
                continue;
            }
            $offset = (int) $source->diff(new DateTimeImmutable((string) $row['meal_date']))->format('%a');
            $targetDate = $target->modify("+{$offset} days")->format('Y-m-d');
            try {
                $this->copyMenu((int) $row['menu_id'], $targetDate, (int) $row['meal_type'], $userId);
                $copied++;
            } catch (BusinessException $exception) {
                $skipped[] = $targetDate . ' ' . (string) $row['supplier_name'] . ': ' . $exception->getMessage();
            }
        }

        return ['copied' => $copied, 'skipped' => $skipped];
    }

    /** @return list<array> */
    public function published(string $from, string $to): array
    {
        $from = $this->date($from)->format('Y-m-d');
        $to = $this->date($to)->format('Y-m-d');
        if ($to < $from) {
            throw new ValidationException('结束日期不能早于开始日期');
        }
        $result = [];
        foreach ($this->menus->publishedRange($from, $to) as $row) {
            $snapshot = json_decode((string) $row['snapshot_json'], true);
            if (is_array($snapshot) && !array_is_list($snapshot)) {
                /** @var array<string, mixed> $snapshot */
                $snapshot = PublicationSnapshot::withStableItemIds($snapshot, (int) $row['publication_id']);
                $result[] = $snapshot + [
                    'publication_id' => (int) $row['publication_id'],
                    'version_no' => (int) $row['version_no'],
                    'is_emergency' => (int) $row['is_emergency'] === 1,
                    'published_at' => (string) $row['published_at'],
                ];
            }
        }

        return $result;
    }

    /** @param mixed $raw */
    /** @return list<array{item_id:int,name:string,category:int,note:string,image_url:string,sort_order:int}> */
    private function normalizeItems(mixed $raw, MenuRule $rule): array
    {
        if (!is_array($raw)) {
            throw new ValidationException('菜品列表格式不正确');
        }
        $items = [];
        $names = [];
        foreach ($raw as $index => $value) {
            if (!is_array($value)) {
                throw new ValidationException('菜品数据格式不正确');
            }
            $name = trim((string) ($value['name'] ?? ''));
            $category = (int) ($value['category'] ?? 0);
            if ($name === '') {
                throw new ValidationException('菜品名称不能为空');
            }
            if (mb_strlen($name) > 160) {
                throw new ValidationException('菜品名称不能超过 160 个字符');
            }
            if (in_array($name, $names, true)) {
                throw new ValidationException("菜品「{$name}」重复");
            }
            if (!isset(MenuRule::CATEGORIES[$category]) || !in_array($category, $rule->allowedCategories(), true)) {
                throw new ValidationException('菜品类别与选餐规则不匹配');
            }
            $names[] = $name;
            $items[] = [
                'item_id' => (int) ($value['item_id'] ?? $value['id'] ?? 0),
                'name' => $name,
                'category' => $category,
                'note' => trim((string) ($value['note'] ?? '')),
                'image_url' => trim((string) ($value['image_url'] ?? '')),
                'sort_order' => (int) ($value['sort_order'] ?? $index),
            ];
        }

        return $items;
    }

    /** @param array<string,mixed> $meal */
    private function mealStatus(array $meal): string
    {
        if (($meal['slot']['service_status'] ?? null) === 2) {
            return 'no_service';
        }
        if ($meal['menus'] === []) {
            return 'no_service';
        }
        /** @var list<array<string,mixed>> $menus */
        $menus = is_array($meal['menus']) ? $meal['menus'] : [];
        $published = array_filter($menus, static fn(array $menu): bool => (int) ($menu['live_status'] ?? 0) === 1);

        return $published === [] ? 'draft' : 'published';
    }

    /** @param array<string,mixed> $row */
    private function formatMenuRow(array $row): array
    {
        $rule = MenuRule::fromRow($row);

        return [
            'id' => (int) $row['menu_id'],
            'supplier_id' => (int) $row['supplier_id'],
            'supplier_name' => (string) $row['supplier_name'],
            'supplier_status' => (int) $row['supplier_status'],
            'rule_type' => $rule->type,
            'rule_name' => MenuRule::TYPES[$rule->type],
            'rule_description' => $rule->description(),
            'choose_count' => $rule->chooseCount,
            'meat_count' => $rule->meatCount,
            'veg_count' => $rule->vegetableCount,
            'main_count' => $rule->mainCount,
            'deadline_override_at' => $row['deadline_override_at'],
            'draft_revision' => (int) $row['draft_revision'],
            'published_version_no' => $row['published_version_no'] === null ? null : (int) $row['published_version_no'],
            'live_status' => $row['live_status'] === null ? null : (int) $row['live_status'],
            'live_publication_id' => $row['live_publication_id'] === null ? null : (int) $row['live_publication_id'],
            'live_snapshot' => $row['live_snapshot'],
            'items' => $row['items'],
        ];
    }

    private function date(string $value): DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new ValidationException('日期格式必须为 YYYY-MM-DD');
        }
        try {
            return new DateTimeImmutable($value, new DateTimeZone('Asia/Shanghai'));
        } catch (Throwable) {
            throw new ValidationException('日期格式必须为 YYYY-MM-DD℃稉宥呮値濞');
        }
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private function nullableDateTime(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable((string) $value, new DateTimeZone('Asia/Shanghai')))->format('Y-m-d H:i:s');
        } catch (Throwable) {
            throw new ValidationException('閹搭亝顒涢弮鍫曟？閺嶇厧绱℃稉宥呮値濞');
        }
    }

    private function snapshotDeadlinePast(mixed $rawSnapshot, DateTimeImmutable $fallback): bool
    {
        if (is_string($rawSnapshot) && $rawSnapshot !== '') {
            $snapshot = json_decode($rawSnapshot, true);
            if (is_array($snapshot) && isset($snapshot['deadline_at']) && is_string($snapshot['deadline_at'])) {
                try {
                    return $this->deadlines->isPast(new DateTimeImmutable($snapshot['deadline_at'], new DateTimeZone('Asia/Shanghai')));
                } catch (Throwable) {
                    // placeholder - garbled text removed
                }
            }
        }

        return $this->deadlines->isPast($fallback);
    }
}
