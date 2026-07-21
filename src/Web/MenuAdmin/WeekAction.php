<?php

declare(strict_types=1);

namespace App\Web\MenuAdmin;

use App\MealMenu\MenuService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class WeekAction
{
    public function __construct(private MenuService $menus) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);

        return ApiResponse::success($this->menus->week($input->queryString('start', date('Y-m-d'))));
    }
}
