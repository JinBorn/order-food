<?php

declare(strict_types=1);

namespace App\Web\Profile;

use App\Shared\Http\ApiResponse;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 查看个人信息：GET /api/profile
 */
final readonly class ProfileAction
{
    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $user = CurrentUser::fromRequest($request);

        return ApiResponse::success(['user' => $user->toArray()]);
    }
}
