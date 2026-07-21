<?php

declare(strict_types=1);

namespace App\Web\Profile;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\User\UserService;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 修改自己的密码：PATCH /api/profile/password
 */
final readonly class ChangePasswordAction
{
    public function __construct(
        private UserService $userService,
    ) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $user = CurrentUser::fromRequest($request);
        $input = new RequestInput($request);

        $this->userService->changeOwnPassword(
            current: $user,
            oldPassword: $input->requiredString('old_password', '原密码'),
            newPassword: $input->requiredString('new_password', '新密码'),
        );

        return ApiResponse::success(null, '密码修改成功');
    }
}
