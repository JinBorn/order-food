<?php

declare(strict_types=1);

namespace App\Web\UserAdmin;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\User\UserService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;

/**
 * 重置用户密码：PATCH /api/users/{id}/password
 */
final readonly class ResetPasswordAction
{
    public function __construct(
        private UserService $userService,
        private CurrentRoute $currentRoute,
    ) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $id = (int) $this->currentRoute->getArgument('id');
        $input = new RequestInput($request);

        $this->userService->resetPassword($id, $input->requiredString('password', '新密码'));

        return ApiResponse::success(null, '密码已重置');
    }
}
