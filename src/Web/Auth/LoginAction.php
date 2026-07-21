<?php

declare(strict_types=1);

namespace App\Web\Auth;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\User\AuthService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 登录接口：POST /api/auth/login
 */
final readonly class LoginAction
{
    public function __construct(
        private AuthService $auth,
    ) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);
        $username = $input->requiredString('username', '用户名');
        $password = $input->requiredString('password', '密码');
        $remember = $input->bool('remember');

        $user = $this->auth->login($username, $password, $remember);

        return ApiResponse::success(['user' => $user->toArray()], '登录成功');
    }
}
