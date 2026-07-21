<?php

declare(strict_types=1);

namespace App\Web\UserAdmin;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\User\UserService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 创建用户：POST /api/users
 */
final readonly class CreateAction
{
    public function __construct(
        private UserService $userService,
    ) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);
        $user = $this->userService->create(
            username: $input->requiredString('username', '用户名'),
            realName: $input->requiredString('real_name', '姓名'),
            branch: $input->int('branch'),
            password: $input->requiredString('password', '初始密码'),
        );

        return ApiResponse::success(['user' => $user->toArray()], '创建成功');
    }
}
