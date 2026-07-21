<?php

declare(strict_types=1);

namespace App\Shared\Exception;

use Throwable;
use Yiisoft\Http\Status;

/**
 * 逻辑/参数校验异常：请求参数缺失或不合法。
 */
final class ValidationException extends AppException
{
    /**
     * @param array<string, string> $errors 字段级错误信息，写入响应 data.errors，便于前端定位。
     */
    public function __construct(
        string $message = '请求参数不合法',
        private readonly array $errors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, Status::BAD_REQUEST, $previous);
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
