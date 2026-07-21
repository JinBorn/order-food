<?php

declare(strict_types=1);

namespace App\Web\MenuAdmin;

use App\MealMenu\MenuService;
use App\Shared\Http\ApiResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;

final readonly class DeleteAction
{
    public function __construct(private MenuService $menus, private CurrentRoute $currentRoute) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $this->menus->delete((int) $this->currentRoute->getArgument('id'));
        return ApiResponse::success(null, '删除成功');
    }
}
