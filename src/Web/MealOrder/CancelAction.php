<?php

declare(strict_types=1);

namespace App\Web\MealOrder;

use App\MealOrder\OrderService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;

final readonly class CancelAction
{
    public function __construct(private OrderService $orders, private CurrentRoute $currentRoute) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $order = $this->orders->cancel(
            CurrentUser::fromRequest($request)->id,
            (int) $this->currentRoute->getArgument('id'),
            (new RequestInput($request))->int('expected_revision', -1),
        );

        return ApiResponse::success(['order' => $order], '订单已取消');
    }
}
