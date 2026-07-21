<?php

declare(strict_types=1);

namespace App\Web\Shared\Middleware;

use App\Shared\Exception\ForbiddenException;
use App\User\AuthService;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 管理员中间件：要求已登录且为管理员（branch=1 或 is_admin=1）。
 *
 * 自包含地完成"登录 + 管理员"双重校验，管理接口只需挂这一个中间件。
 */
final readonly class AdminMiddleware implements MiddlewareInterface
{
    public function __construct(
        private AuthService $auth,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $user = $this->auth->requireUser();

        if (!$user->isAdministrator()) {
            throw new ForbiddenException('需要管理员权限');
        }

        return $handler->handle($request->withAttribute(CurrentUser::ATTRIBUTE, $user));
    }
}
