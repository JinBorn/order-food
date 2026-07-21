<?php

declare(strict_types=1);

namespace App\Web\Auth;

use App\Shared\Http\ApiResponse;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 当前登录用户信息：GET /api/auth/me
 *
 * 挂 AuthMiddleware，用户已在请求属性中。
 */
final readonly class MeAction
{
    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $user = CurrentUser::fromRequest($request);

        return ApiResponse::success(['user' => $user->toArray()]);
    }
}
