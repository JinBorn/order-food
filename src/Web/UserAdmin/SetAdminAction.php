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
 * 设置/取消管理员标记：PATCH /api/users/{id}/admin
 */
final readonly class SetAdminAction
{
    public function __construct(
        private UserService $userService,
        private CurrentRoute $currentRoute,
    ) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $id = (int) $this->currentRoute->getArgument('id');
        $input = new RequestInput($request);

        $user = $this->userService->setAdmin($id, $input->int('is_admin', -1));

        return ApiResponse::success(['user' => $user->toArray()], '操作成功');
    }
}
