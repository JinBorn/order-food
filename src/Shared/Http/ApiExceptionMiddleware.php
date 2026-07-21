<?php

declare(strict_types=1);

namespace App\Shared\Http;

use App\Shared\Exception\AppException;
use App\Shared\Exception\ValidationException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Http\Status;

/**
 * API 统一异常处理中间件。
 *
 * 挂在 /api 分组最外层：
 *  - 预期异常（{@see AppException} 子类）转为对应业务码的统一 JSON。
 *  - 非预期异常转 500，记录 error 日志（含堆栈），响应不泄露内部细节。
 */
final readonly class ApiExceptionMiddleware implements MiddlewareInterface
{
    public function __construct(
        private LoggerInterface $logger,
        private bool $debug = false,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (ValidationException $e) {
            return ApiResponse::error(
                $e->businessCode(),
                $e->getMessage(),
                $e->errors() === [] ? null : ['errors' => $e->errors()],
            );
        } catch (AppException $e) {
            return ApiResponse::error($e->businessCode(), $e->getMessage());
        } catch (Throwable $e) {
            $this->logger->error(
                sprintf(
                    'API 未处理异常：%s，位置 %s:%d%s%s',
                    $e->getMessage(),
                    $e->getFile(),
                    $e->getLine(),
                    PHP_EOL,
                    $e->getTraceAsString(),
                ),
                ['exception' => $e],
            );

            // message 永远是面向用户的友好文案，原始异常不暴露给前端；
            // debug 模式把细节放进 data.debug 方便开发排查（前端弹窗只读 message）。
            return ApiResponse::error(
                Status::INTERNAL_SERVER_ERROR,
                '服务器开小差了，请稍后重试',
                $this->debug ? ['debug' => ['exception' => $e::class, 'message' => $e->getMessage()]] : null,
            );
        }
    }
}
