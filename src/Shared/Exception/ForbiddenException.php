<?php

declare(strict_types=1);

namespace App\Shared\Exception;

use Throwable;
use Yiisoft\Http\Status;

/**
 * 授权异常：已登录但无权访问该资源。
 */
final class ForbiddenException extends AppException
{
    public function __construct(string $message = '无权访问', ?Throwable $previous = null)
    {
        parent::__construct($message, Status::FORBIDDEN, $previous);
    }
}
