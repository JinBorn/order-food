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
 * 编辑用户（姓名、部门）：PUT /api/users/{id}
 */
final readonly class UpdateAction
{
    public function __construct(
        private UserService $userService,
        private CurrentRoute $currentRoute,
    ) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $id = (int) $this->currentRoute->getArgument('id');
        $input = new RequestInput($request);

        $user = $this->userService->update(
            id: $id,
            realName: $input->requiredString('real_name', '姓名'),
            branch: $input->int('branch'),
        );

        return ApiResponse::success(['user' => $user->toArray()], '保存成功');
    }
}
