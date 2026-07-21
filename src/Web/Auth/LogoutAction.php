<?php

declare(strict_types=1);

namespace App\Web\Auth;

use App\Shared\Http\ApiResponse;
use App\User\AuthService;
use Psr\Http\Message\ResponseInterface;

/**
 * 登出接口：POST /api/auth/logout
 */
final readonly class LogoutAction
{
    public function __construct(
        private AuthService $auth,
    ) {}

    public function __invoke(): ResponseInterface
    {
        $this->auth->logout();

        return ApiResponse::success(null, '已退出登录');
    }
}
