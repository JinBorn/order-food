<?php

declare(strict_types=1);

namespace App\Web\MealOrder;

use App\MealOrder\OrderService;
use App\Shared\Http\ApiResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;

final readonly class RevisionsAction
{
    public function __construct(private OrderService $orders, private CurrentRoute $currentRoute) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        return ApiResponse::success([
            'items' => $this->orders->revisions((int) $this->currentRoute->getArgument('id')),
        ]);
    }
}
