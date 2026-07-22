<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\MealMenu\MenuRule;
use App\MealOrder\OrderSelectionValidator;
use App\Shared\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

final class OrderSelectionValidatorTest extends TestCase
{
    public function testAcceptsExactSelections(): void
    {
        foreach (self::validSelections() as [$rule, $selection]) {
            $items = (new OrderSelectionValidator())->validate($this->snapshot($rule), $selection);

            self::assertSame($selection, array_column($items, 'item_id'));
        }
    }

    /** @return iterable<string, array{array<string, int|null>, list<int>}> */
    public static function validSelections(): iterable
    {
        yield 'single' => [['type' => MenuRule::SINGLE, 'choose_count' => null, 'meat_count' => null, 'veg_count' => null], [1]];
        yield 'choose' => [['type' => MenuRule::CHOOSE, 'choose_count' => 2, 'meat_count' => null, 'veg_count' => null], [1, 2]];
        yield 'meat and vegetable' => [['type' => MenuRule::MEAT_VEGETABLE, 'choose_count' => null, 'meat_count' => 2, 'veg_count' => 1], [4, 5, 6]];
        yield 'main combination' => [['type' => MenuRule::MAIN_MEAT_VEGETABLE, 'choose_count' => null, 'meat_count' => 1, 'veg_count' => 1], [3, 4, 6]];
    }

    public function testRejectsEmptySelection(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('请选择菜品');

        (new OrderSelectionValidator())->validate($this->combinationSnapshot(), []);
    }

    public function testRejectsDuplicateSelection(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('不能重复选择同一道菜');

        (new OrderSelectionValidator())->validate($this->combinationSnapshot(), [3, 4, 4, 6]);
    }

    public function testRejectsUnknownItem(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('所选菜品不属于当前菜单');

        (new OrderSelectionValidator())->validate($this->combinationSnapshot(), [3, 4, 99]);
    }

    public function testRejectsWrongCategory(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('所选菜品类别与选餐规则不匹配');

        (new OrderSelectionValidator())->validate($this->combinationSnapshot(), [1, 4, 6]);
    }

    public function testRejectsTooFewItems(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('所选菜品数量不符合规则');

        (new OrderSelectionValidator())->validate($this->combinationSnapshot(), [3, 4]);
    }

    public function testRejectsTooManyItems(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('所选菜品数量不符合规则');

        (new OrderSelectionValidator())->validate($this->combinationSnapshot(), [3, 4, 5, 6]);
    }

    public function testRejectsMultipleMainDishesForMainCombination(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('所选菜品数量不符合规则');

        (new OrderSelectionValidator())->validate($this->combinationSnapshot(), [3, 7, 4, 6]);
    }

    /** @return array<string, mixed> */
    private function combinationSnapshot(): array
    {
        return $this->snapshot([
            'type' => MenuRule::MAIN_MEAT_VEGETABLE,
            'choose_count' => null,
            'meat_count' => 1,
            'veg_count' => 1,
        ]);
    }

    /** @param array<string, int|null> $rule */
    /** @return array<string, mixed> */
    private function snapshot(array $rule): array
    {
        return [
            'rule' => $rule,
            'items' => [
                ['item_id' => 1, 'name' => '普通一', 'category' => MenuRule::CATEGORY_PLAIN],
                ['item_id' => 2, 'name' => '普通二', 'category' => MenuRule::CATEGORY_PLAIN],
                ['item_id' => 3, 'name' => '主菜', 'category' => MenuRule::CATEGORY_MAIN],
                ['item_id' => 7, 'name' => '主菜二', 'category' => MenuRule::CATEGORY_MAIN],
                ['item_id' => 4, 'name' => '荤菜一', 'category' => MenuRule::CATEGORY_MEAT],
                ['item_id' => 5, 'name' => '荤菜二', 'category' => MenuRule::CATEGORY_MEAT],
                ['item_id' => 6, 'name' => '素菜', 'category' => MenuRule::CATEGORY_VEGETABLE],
            ],
        ];
    }
}
