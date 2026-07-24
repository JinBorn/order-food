<?php

declare(strict_types=1);

namespace App\MealSummary;

use App\MealOrder\MealOrder;
use App\Shared\Exception\ValidationException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * 点餐汇总筛选值对象。
 *
 * 四个汇总视图与 CSV 导出共用同一组筛选条件,保证「页面显示 = 导出内容」单一口径。
 */
final readonly class SummaryFilter
{
    private const TIMEZONE = 'Asia/Shanghai';

    /** 日期范围跨度上限(天,含首尾),避免无界聚合拖垮数据库。 */
    public const MAX_RANGE_DAYS = 62;

    public function __construct(
        public string $dateFrom,
        public string $dateTo,
        public ?int $mealType = null,
        public ?int $branch = null,
        public string $keyword = '',
    ) {}

    /**
     * 从 query 参数构造并校验;日期缺省为「今天」(Asia/Shanghai)。
     */
    public static function fromQuery(
        string $dateFrom,
        string $dateTo,
        ?int $mealType,
        ?int $branch,
        string $keyword,
    ): self {
        $today = (new DateTimeImmutable('today', new DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
        $from = self::date($dateFrom, $today);
        $to = self::date($dateTo, $today);
        if ($to < $from) {
            throw new ValidationException('结束日期不能早于开始日期');
        }
        $spanDays = (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days;
        if ($spanDays === false || $spanDays + 1 > self::MAX_RANGE_DAYS) {
            throw new ValidationException('日期范围不能超过 ' . self::MAX_RANGE_DAYS . ' 天');
        }
        if ($mealType !== null && !isset(MealOrder::MEAL_TYPES[$mealType])) {
            throw new ValidationException('餐次不合法');
        }

        return new self(
            dateFrom: $from,
            dateTo: $to,
            mealType: $mealType,
            branch: $branch,
            keyword: trim($keyword),
        );
    }

    /**
     * 校验 YYYY-MM-DD 格式;空值回退默认值。
     */
    private static function date(string $value, string $default): string
    {
        $value = trim($value);
        if ($value === '') {
            return $default;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new ValidationException('日期格式必须为 YYYY-MM-DD');
        }

        return $value;
    }
}
