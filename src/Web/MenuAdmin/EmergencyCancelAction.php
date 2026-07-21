<?php

declare(strict_types=1);

namespace App\Web\MenuAdmin;

use App\MealMenu\MenuService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;

final readonly class EmergencyCancelAction
{
    public function __construct(private MenuService $menus, private CurrentRoute $currentRoute) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $this->menus->emergencyCancel((int) $this->currentRoute->getArgument('id'), CurrentUser::fromRequest($request)->id, (new RequestInput($request))->requiredString('reason', '紧急取消原因'));

        return ApiResponse::success();
    }
}
