<?php

declare(strict_types=1);

namespace App\MealOrder;

use App\MealMenu\MenuRule;
use App\Shared\Exception\ValidationException;

final class OrderSelectionValidator
{
    /**
     * @param array<string, mixed> $publicationSnapshot
     * @param list<int> $selectedItemIds
     * @return list<array{item_id:int,name:string,category:int,category_name:string,note:string,image_url:?string,sort_order:int}>
     */
    public function validate(array $publicationSnapshot, array $selectedItemIds): array
    {
        if ($selectedItemIds === []) {
            throw new ValidationException('请选择菜品');
        }

        $normalizedIds = [];
        foreach ($selectedItemIds as $itemId) {
            if ($itemId < 1) {
                throw new ValidationException('菜品标识不合法');
            }
            if (isset($normalizedIds[$itemId])) {
                throw new ValidationException('不能重复选择同一道菜');
            }
            $normalizedIds[$itemId] = true;
        }

        $ruleData = $publicationSnapshot['rule'] ?? null;
        if (!is_array($ruleData)) {
            throw new ValidationException('菜单规则快照不完整');
        }
        $rule = MenuRule::create(
            (int) ($ruleData['type'] ?? 0),
            $this->nullableInt($ruleData['choose_count'] ?? null),
            $this->nullableInt($ruleData['meat_count'] ?? null),
            $this->nullableInt($ruleData['veg_count'] ?? null),
            (int) ($ruleData['main_count'] ?? 1),
        );

        $rawItems = $publicationSnapshot['items'] ?? null;
        if (!is_array($rawItems)) {
            throw new ValidationException('菜单菜品快照不完整');
        }

        /** @var array<int, array{item_id:int,name:string,category:int,category_name:string,note:string,image_url:?string,sort_order:int}> $itemsById */
        $itemsById = [];
        foreach ($rawItems as $rawItem) {
            if (!is_array($rawItem)) {
                throw new ValidationException('菜单菜品快照不完整');
            }
            $itemId = (int) ($rawItem['item_id'] ?? 0);
            $category = (int) ($rawItem['category'] ?? 0);
            if ($itemId < 1 || isset($itemsById[$itemId]) || !isset(MenuRule::CATEGORIES[$category])) {
                throw new ValidationException('菜单菜品快照不完整');
            }
            $imageUrl = trim((string) ($rawItem['image_url'] ?? ''));
            $itemsById[$itemId] = [
                'item_id' => $itemId,
                'name' => (string) ($rawItem['name'] ?? ''),
                'category' => $category,
                'category_name' => (string) ($rawItem['category_name'] ?? MenuRule::CATEGORIES[$category]),
                'note' => (string) ($rawItem['note'] ?? ''),
                'image_url' => $imageUrl === '' ? null : $imageUrl,
                'sort_order' => (int) ($rawItem['sort_order'] ?? 0),
            ];
        }

        $selectedItems = [];
        $counts = [];
        foreach ($selectedItemIds as $itemId) {
            $item = $itemsById[$itemId] ?? null;
            if ($item === null) {
                throw new ValidationException('所选菜品不属于当前菜单');
            }
            $category = $item['category'];
            if (!in_array($category, $rule->allowedCategories(), true)) {
                throw new ValidationException('所选菜品类别与选餐规则不匹配');
            }
            $counts[$category] = ($counts[$category] ?? 0) + 1;
            $selectedItems[] = $item;
        }

        $expected = $this->expectedCounts($rule);
        foreach ($expected as $category => $required) {
            if (($counts[$category] ?? 0) !== $required) {
                throw new ValidationException($this->countError($rule));
            }
        }
        foreach ($counts as $category => $count) {
            if (!isset($expected[$category]) && $count > 0) {
                throw new ValidationException('所选菜品类别与选餐规则不匹配');
            }
        }

        return $selectedItems;
    }

    /** @return array<int, int> */
    private function expectedCounts(MenuRule $rule): array
    {
        return match ($rule->type) {
            MenuRule::SINGLE => [MenuRule::CATEGORY_PLAIN => 1],
            MenuRule::CHOOSE => [MenuRule::CATEGORY_PLAIN => $rule->chooseCount ?? 0],
            MenuRule::MEAT_VEGETABLE => [
                MenuRule::CATEGORY_MEAT => $rule->meatCount ?? 0,
                MenuRule::CATEGORY_VEGETABLE => $rule->vegetableCount ?? 0,
            ],
            MenuRule::MAIN_MEAT_VEGETABLE => [
                MenuRule::CATEGORY_MAIN => $rule->mainCount,
                MenuRule::CATEGORY_MEAT => $rule->meatCount ?? 0,
                MenuRule::CATEGORY_VEGETABLE => $rule->vegetableCount ?? 0,
            ],
        };
    }

    private function countError(MenuRule $rule): string
    {
        return '所选菜品数量不符合规则：' . $rule->description();
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
