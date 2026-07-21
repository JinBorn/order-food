<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\MealMenu\PublicationSnapshot;
use PHPUnit\Framework\TestCase;

final class PublicationSnapshotTest extends TestCase
{
    public function testKeepsRealItemIds(): void
    {
        $snapshot = PublicationSnapshot::withStableItemIds([
            'items' => [['item_id' => 42, 'name' => '菜品']],
        ], 7);

        self::assertSame(42, $snapshot['items'][0]['item_id']);
    }

    public function testGeneratesStableLegacyItemIdsFromPublicationAndPosition(): void
    {
        $snapshot = ['items' => [['name' => '菜品一'], ['name' => '菜品二']]];

        $first = PublicationSnapshot::withStableItemIds($snapshot, 7);
        $second = PublicationSnapshot::withStableItemIds($snapshot, 7);

        self::assertSame([7_000_001, 7_000_002], array_column($first['items'], 'item_id'));
        self::assertSame($first, $second);
    }
}
