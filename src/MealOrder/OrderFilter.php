<?php

declare(strict_types=1);

namespace App\MealOrder;

use App\Shared\Exception\ValidationException;

final readonly class OrderFilter
{
    public function __construct(
        public int $page = 1,
        public int $pageSize = 50,
        public string $keyword = '',
        public ?int $branch = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?int $mealType = null,
        public ?int $supplierId = null,
        public ?int $status = null,
        public ?int $userId = null,
    ) {}

    public static function create(
        int $page,
        int $pageSize,
        string $keyword,
        ?int $branch,
        ?string $from,
        ?string $to,
        ?int $mealType,
        ?int $supplierId,
        ?int $status,
        ?int $userId,
    ): self {
        $from = self::nullableDate($from);
        $to = self::nullableDate($to);
        if ($from !== null && $to !== null && $to < $from) {
            throw new ValidationException('结束日期不能早于开始日期');
        }
        if ($mealType !== null && !isset(MealOrder::MEAL_TYPES[$mealType])) {
            throw new ValidationException('餐次不合法');
        }
        if ($status !== null && !isset(MealOrder::STATUSES[$status])) {
            throw new ValidationException('订单状态不合法');
        }

        return new self(
            page: max(1, $page),
            pageSize: min(100, max(1, $pageSize)),
            keyword: trim($keyword),
            branch: $branch,
            from: $from,
            to: $to,
            mealType: $mealType,
            supplierId: $supplierId,
            status: $status,
            userId: $userId,
        );
    }

    private static function nullableDate(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new ValidationException('日期格式必须为 YYYY-MM-DD');
        }

        return $value;
    }
}
