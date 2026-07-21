<?php

declare(strict_types=1);

namespace App\Shared\Exception;

use RuntimeException;
use Throwable;

/**
 * 应用异常基类。
 *
 * 所有可预期、需转成统一 JSON 的异常都继承此类：
 *  - {@see BusinessException} 业务异常（用户可见、预期内，如"用户名已存在"）。
 *  - {@see ValidationException} 逻辑/参数异常（请求不合法）。
 *  - {@see AuthException} 认证异常（未登录）。
 *  - {@see ForbiddenException} 授权异常（无权限）。
 *  - {@see NotFoundException} 资源不存在。
 *
 * 未继承此类的异常视为"错误异常"（非预期），由全局处理转 500 并记录 error 日志。
 */
abstract class AppException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $businessCode,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $businessCode, $previous);
    }

    /**
     * 业务状态码，写入统一响应的 code 字段。
     */
    public function businessCode(): int
    {
        return $this->businessCode;
    }
}
