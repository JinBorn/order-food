<?php

declare(strict_types=1);

namespace App\Shared\Exception;

use Throwable;
use Yiisoft\Http\Status;

/**
 * 业务异常：预期内、用户可见的业务规则冲突（如"用户名已存在""旧密码不正确"）。
 */
final class BusinessException extends AppException
{
    public function __construct(string $message, int $businessCode = Status::BAD_REQUEST, ?Throwable $previous = null)
    {
        parent::__construct($message, $businessCode, $previous);
    }
}
