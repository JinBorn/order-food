<?php

declare(strict_types=1);

namespace App\Web\MenuAdmin;

use App\MealMenu\MenuService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class CopyWeekAction
{
    public function __construct(private MenuService $menus) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);

        return ApiResponse::success($this->menus->copyWeek(
            $input->requiredString('source_start', '源周开始日期'),
            $input->requiredString('target_start', '目标周开始日期'),
            CurrentUser::fromRequest($request)->id,
        ));
    }
}
