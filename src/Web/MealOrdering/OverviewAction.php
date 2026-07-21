<?php

declare(strict_types=1);

namespace App\Web\MealOrdering;

use App\MealOrder\OrderService;
use App\Shared\Http\ApiResponse;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class OverviewAction
{
    public function __construct(private OrderService $orders) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        return ApiResponse::success($this->orders->overview(CurrentUser::fromRequest($request)->id));
    }
}
