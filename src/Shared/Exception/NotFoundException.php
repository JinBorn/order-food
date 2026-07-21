<?php

declare(strict_types=1);

namespace App\Shared\Exception;

use Throwable;
use Yiisoft\Http\Status;

/**
 * 资源不存在异常。
 */
final class NotFoundException extends AppException
{
    public function __construct(string $message = '资源不存在', ?Throwable $previous = null)
    {
        parent::__construct($message, Status::NOT_FOUND, $previous);
    }
}
