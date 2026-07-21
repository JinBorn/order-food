<?php

declare(strict_types=1);

namespace App\Web\UserAdmin;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\User\UserFilter;
use App\User\UserService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 用户列表：GET /api/users
 */
final readonly class ListAction
{
    public function __construct(
        private UserService $userService,
    ) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);
        $filter = UserFilter::create(
            page: $input->queryInt('page', 1),
            pageSize: $input->queryInt('pageSize', 20),
            branch: $input->queryIntOrNull('branch'),
            status: $input->queryIntOrNull('status'),
            keyword: $input->queryString('keyword'),
        );

        return ApiResponse::success($this->userService->list($filter));
    }
}
