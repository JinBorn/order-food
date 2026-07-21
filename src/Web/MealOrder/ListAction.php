<?php

declare(strict_types=1);

namespace App\Web\MealOrder;

use App\MealOrder\OrderFilter;
use App\MealOrder\OrderService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class ListAction
{
    public function __construct(private OrderService $orders) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);
        $filter = OrderFilter::create(
            page: $input->queryInt('page', 1),
            pageSize: $input->queryInt('pageSize', 50),
            keyword: $input->queryString('keyword'),
            branch: $input->queryIntOrNull('branch'),
            from: $input->queryString('from'),
            to: $input->queryString('to'),
            mealType: $input->queryIntOrNull('mealType'),
            supplierId: $input->queryIntOrNull('supplierId'),
            status: $input->queryIntOrNull('status'),
            userId: $input->queryIntOrNull('userId'),
        );

        return ApiResponse::success($this->orders->list($filter));
    }
}
