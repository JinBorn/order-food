<?php

declare(strict_types=1);

namespace App\Web\MenuAdmin;

use App\MealMenu\MenuService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class CopyMenuAction
{
    public function __construct(private MenuService $menus) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);

        return ApiResponse::success(['menu' => $this->menus->copyMenu(
            $input->int('source_menu_id'),
            $input->requiredString('target_date', '目标日期'),
            $input->int('target_meal_type') ?: null,
            CurrentUser::fromRequest($request)->id,
        )]);
    }
}
