<?php

declare(strict_types=1);

namespace App\MealMenu;

final class PublicationSnapshot
{
    private const LEGACY_ITEM_SCALE = 1_000_000;

    /**
     * 为早期 publication 快照补充确定性的条目标识。
     * 新快照保留真实菜单项 ID；旧快照使用 publication ID + 原始顺序生成稳定正整数。
     *
     * @param array<array-key, mixed> $snapshot
     * @return array<string, mixed>
     */
    public static function withStableItemIds(array $snapshot, int $publicationId): array
    {
        if (array_is_list($snapshot)) {
            return [];
        }
        /** @var array<string, mixed> $snapshot */
        $rawItems = $snapshot['items'] ?? null;
        if (!is_array($rawItems) || !array_is_list($rawItems)) {
            return $snapshot;
        }

        $items = [];
        foreach ($rawItems as $index => $rawItem) {
            if (!is_array($rawItem) || array_is_list($rawItem)) {
                $items[] = $rawItem;
                continue;
            }
            /** @var array<string, mixed> $rawItem */
            $itemId = (int) ($rawItem['item_id'] ?? 0);
            if ($itemId < 1) {
                $itemId = ($publicationId * self::LEGACY_ITEM_SCALE) + $index + 1;
            }
            $items[] = ['item_id' => $itemId] + $rawItem;
        }
        $snapshot['items'] = $items;

        return $snapshot;
    }
}
