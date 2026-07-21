<?php

declare(strict_types=1);

namespace App\Shared\Exception;

use Throwable;
use Yiisoft\Http\Status;

/**
 * 认证异常：未登录或登录态失效。
 */
final class AuthException extends AppException
{
    public function __construct(string $message = '请先登录', ?Throwable $previous = null)
    {
        parent::__construct($message, Status::UNAUTHORIZED, $previous);
    }
}
