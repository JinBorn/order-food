<?php

declare(strict_types=1);

namespace App\Web\MealSummary;

use App\MealSummary\SummaryFilter;
use App\MealSummary\SummaryService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 供应商报数视图:按「日期+餐次+供应商」分组的菜品份数汇总。
 */
final readonly class DishesAction
{
    public function __construct(private SummaryService $summaries) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);
        $filter = SummaryFilter::fromQuery(
            dateFrom: $input->queryString('date_from'),
            dateTo: $input->queryString('date_to'),
            mealType: $input->queryIntOrNull('meal_type'),
            branch: $input->queryIntOrNull('branch'),
            keyword: $input->queryString('keyword'),
        );

        return ApiResponse::success($this->summaries->dishes($filter));
    }
}
