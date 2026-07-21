<?php

declare(strict_types=1);

namespace App\User;

/**
 * 用户列表查询条件。
 *
 * branch/status 用可空整数：null 表示"不筛选"，具体数值（含 0=禁用）表示按值筛选。
 * 这样才能既支持"查全部"，又支持"只看禁用用户"。
 */
final readonly class UserFilter
{
    public function __construct(
        public int $page = 1,
        public int $pageSize = 20,
        public ?int $branch = null,
        public ?int $status = null,
        public string $keyword = '',
    ) {}

    public static function create(int $page, int $pageSize, ?int $branch, ?int $status, string $keyword): self
    {
        $page = max(1, $page);
        $pageSize = min(100, max(1, $pageSize));

        return new self($page, $pageSize, $branch, $status, trim($keyword));
    }
}
