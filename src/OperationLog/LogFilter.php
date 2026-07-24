<?php

declare(strict_types=1);

namespace App\OperationLog;

use App\Shared\Exception\ValidationException;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * 操作日志查询筛选值对象。
 *
 * 日期缺省为「最近 7 天」（今天-6 ~ 今天，Asia/Shanghai）；
 * 范围上限 92 天（审计翻查需要比点餐汇总更宽的窗口）。
 */
final readonly class LogFilter
{
    private const TIMEZONE = 'Asia/Shanghai';

    /** 日期范围跨度上限（天，含首尾），避免无界扫描拖垮数据库。 */
    public const MAX_RANGE_DAYS = 92;

    /** 默认查询跨度（天，含首尾）。 */
    public const DEFAULT_RANGE_DAYS = 7;

    /** 默认每页条数。 */
    public const DEFAULT_PAGE_SIZE = 20;

    /** 每页条数上限。 */
    public const MAX_PAGE_SIZE = 100;

    public function __construct(
        public string $dateFrom,
        public string $dateTo,
        public string $keyword = '',
        public string $module = '',
        public ?int $result = null,
        public int $page = 1,
        public int $pageSize = self::DEFAULT_PAGE_SIZE,
    ) {}

    /**
     * 从 query 参数构造并校验；日期缺省为最近 7 天。
     *
     * @param ?int $result null=全部，1=成功，0=失败
     */
    public static function fromQuery(
        string $dateFrom,
        string $dateTo,
        string $keyword,
        string $module,
        ?int $result,
        int $page,
        int $pageSize,
    ): self {
        $today = new DateTimeImmutable('today', new DateTimeZone(self::TIMEZONE));
        $defaultFrom = $today->sub(new DateInterval('P' . (self::DEFAULT_RANGE_DAYS - 1) . 'D'))->format('Y-m-d');
        $from = self::date($dateFrom, $defaultFrom);
        $to = self::date($dateTo, $today->format('Y-m-d'));
        if ($to < $from) {
            throw new ValidationException('结束日期不能早于开始日期');
        }
        $spanDays = (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days;
        if ($spanDays === false || $spanDays + 1 > self::MAX_RANGE_DAYS) {
            throw new ValidationException('日期范围不能超过 ' . self::MAX_RANGE_DAYS . ' 天');
        }
        $module = trim($module);
        if ($module !== '' && !isset(OperationLog::MODULES[$module])) {
            throw new ValidationException('模块不合法');
        }
        if ($result !== null && !isset(OperationLog::RESULTS[$result])) {
            throw new ValidationException('结果值不合法');
        }

        return new self(
            dateFrom: $from,
            dateTo: $to,
            keyword: trim($keyword),
            module: $module,
            result: $result,
            page: max(1, $page),
            pageSize: min(self::MAX_PAGE_SIZE, max(1, $pageSize)),
        );
    }

    /**
     * 校验 YYYY-MM-DD 格式；空值回退默认值。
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
