<?php

declare(strict_types=1);

namespace App\Web\MenuAdmin;

use App\MealMenu\MenuService;
use App\Shared\Http\ApiResponse;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;

final readonly class NoServiceAction
{
    public function __construct(private MenuService $menus, private CurrentRoute $currentRoute) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $this->menus->setNoService((string) $this->currentRoute->getArgument('date'), (int) $this->currentRoute->getArgument('mealType'), CurrentUser::fromRequest($request)->id);

        return ApiResponse::success();
    }
}
