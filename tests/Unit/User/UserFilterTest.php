<?php

declare(strict_types=1);

namespace App\Tests\Unit\User;

use App\User\UserFilter;
use PHPUnit\Framework\TestCase;

final class UserFilterTest extends TestCase
{
    public function testFilterNormalizesPaginationAndKeyword(): void
    {
        $filter = UserFilter::create(0, 200, null, null, '  张三  ');

        self::assertSame(1, $filter->page);
        self::assertSame(100, $filter->pageSize);
        self::assertSame('张三', $filter->keyword);
    }

    public function testDisabledStatusIsPreservedAsFilterValue(): void
    {
        $filter = UserFilter::create(1, 20, null, 0, '');

        self::assertSame(0, $filter->status);
    }
}
