<?php

declare(strict_types=1);

namespace App\MealMenu;

use App\Shared\Exception\ValidationException;

final class MenuRule
{
    public const SINGLE = 1;
    public const CHOOSE = 2;
    public const MEAT_VEGETABLE = 3;
    public const MAIN_MEAT_VEGETABLE = 4;

    public const CATEGORY_PLAIN = 1;
    public const CATEGORY_MAIN = 2;
    public const CATEGORY_MEAT = 3;
    public const CATEGORY_VEGETABLE = 4;

    /** @var array<int, string> */
    public const TYPES = [
        self::SINGLE => '单选',
        self::CHOOSE => '任选 X 个',
        self::MEAT_VEGETABLE => 'X 荤 X 素',
        self::MAIN_MEAT_VEGETABLE => '主菜 N 选 1 + X 荤 X 素',
    ];

    /** @var array<int, string> */
    public const CATEGORIES = [
        self::CATEGORY_PLAIN => '普通菜',
        self::CATEGORY_MAIN => '主菜',
        self::CATEGORY_MEAT => '荤菜',
        self::CATEGORY_VEGETABLE => '素菜',
    ];

    public function __construct(
        public int $type,
        public ?int $chooseCount = null,
        public ?int $meatCount = null,
        public ?int $vegetableCount = null,
        public int $mainCount = 1,
    ) {}

    public static function create(int $type, ?int $chooseCount, ?int $meatCount, ?int $vegetableCount, int $mainCount = 1): self
    {
        if (!isset(self::TYPES[$type])) {
            throw new ValidationException('选餐规则不合法');
        }

        if ($type === self::CHOOSE && ($chooseCount === null || $chooseCount < 1)) {
            throw new ValidationException('任选数量必须是正整数');
        }

        if ($type === self::MAIN_MEAT_VEGETABLE && $mainCount < 1) {
            throw new ValidationException('主菜数量必须是正整数');
        }
        if (in_array($type, [self::MEAT_VEGETABLE, self::MAIN_MEAT_VEGETABLE], true)
            && ($meatCount === null || $meatCount < 1 || $vegetableCount === null || $vegetableCount < 1)) {
            throw new ValidationException('荤菜和素菜数量必须是正整数');
        }

        return new self($type, $chooseCount, $meatCount, $vegetableCount, $mainCount);
    }

    /** @return list<int> */
    public function allowedCategories(): array
    {
        return match ($this->type) {
            self::SINGLE, self::CHOOSE => [self::CATEGORY_PLAIN],
            self::MEAT_VEGETABLE => [self::CATEGORY_MEAT, self::CATEGORY_VEGETABLE],
            self::MAIN_MEAT_VEGETABLE => [self::CATEGORY_MAIN, self::CATEGORY_MEAT, self::CATEGORY_VEGETABLE],
        };
    }

    public function description(): string
    {
        return match ($this->type) {
            self::SINGLE => '单选 1 个普通菜',
            self::CHOOSE => sprintf('任选 %d 个普通菜', $this->chooseCount ?? 0),
            self::MEAT_VEGETABLE => sprintf('任选 %d 荤 + %d 素', $this->meatCount ?? 0, $this->vegetableCount ?? 0),
            self::MAIN_MEAT_VEGETABLE => sprintf('主菜 %d 选 1 + %d 荤 + %d 素', $this->mainCount, $this->meatCount ?? 0, $this->vegetableCount ?? 0),
        };
    }

    /** @param array<int, int> $counts */
    public function validateCounts(array $counts): void
    {
        foreach ($this->allowedCategories() as $category) {
            if (($counts[$category] ?? 0) < $this->requiredCount($category)) {
                throw new ValidationException('菜品数量不足，无法发布');
            }
        }
    }

    private function requiredCount(int $category): int
    {
        return match (true) {
            $this->type === self::SINGLE && $category === self::CATEGORY_PLAIN => 1,
            $this->type === self::CHOOSE && $category === self::CATEGORY_PLAIN => $this->chooseCount ?? 0,
            $this->type === self::MEAT_VEGETABLE && $category === self::CATEGORY_MEAT => $this->meatCount ?? 0,
            $this->type === self::MEAT_VEGETABLE && $category === self::CATEGORY_VEGETABLE => $this->vegetableCount ?? 0,
            $this->type === self::MAIN_MEAT_VEGETABLE && $category === self::CATEGORY_MAIN => $this->mainCount,
            $this->type === self::MAIN_MEAT_VEGETABLE && $category === self::CATEGORY_MEAT => $this->meatCount ?? 0,
            $this->type === self::MAIN_MEAT_VEGETABLE && $category === self::CATEGORY_VEGETABLE => $this->vegetableCount ?? 0,
            default => 0,
        };
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return self::create(
            (int) ($row['rule_type'] ?? self::SINGLE),
            self::nullableInt($row['choose_count'] ?? null),
            self::nullableInt($row['meat_count'] ?? null),
            self::nullableInt($row['veg_count'] ?? null),
            (int) ($row['main_count'] ?? 1),
        );
    }

    private static function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
