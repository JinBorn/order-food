<?php

declare(strict_types=1);

namespace App\Web\Shared\Middleware;

use App\User\AuthService;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 认证中间件：要求已登录，否则抛认证异常（由 ApiExceptionMiddleware 转 401 JSON）。
 *
 * 校验通过后把当前用户写入请求属性供后续 Action 使用。自包含，不依赖其他中间件顺序。
 */
final readonly class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(
        private AuthService $auth,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $user = $this->auth->requireUser();

        return $handler->handle($request->withAttribute(CurrentUser::ATTRIBUTE, $user));
    }
}
