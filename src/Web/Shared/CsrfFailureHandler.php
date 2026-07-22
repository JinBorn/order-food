<?php

declare(strict_types=1);

namespace App\Web\Shared;

use App\Shared\Http\ApiResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Http\Status;

/**
 * CSRF 校验失败的统一响应。
 *
 * 默认的 CsrfTokenMiddleware 失败时返回纯文本 "Unprocessable entity"，
 * 前端 JSON 解析失败只能提示"服务器响应异常"。典型触发场景是登录页
 * 长时间开着（或走了浏览器缓存），页面里的 token 对应的会话已过期。
 * 这里改为统一 JSON 结构，给出用户能理解、能自救的提示。
 */
final readonly class CsrfFailureHandler implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return ApiResponse::error(
            Status::UNPROCESSABLE_ENTITY,
            '页面已过期，请刷新页面后重试',
            null,
            Status::UNPROCESSABLE_ENTITY,
        );
    }
}
